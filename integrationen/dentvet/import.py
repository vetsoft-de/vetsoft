#!/usr/bin/python3 -I
"""Zahnröntgen aus QuantorDentVet (FireCR Dental) in VetSoft übernehmen: je Aufnahme ein JPG + vs_roentgen-Eintrag.

Quelle: der Ordner "Database" der DentVet-Installation (Windows: C:\\QuantorDentVet 3.0\\Database), am Server
als Freigabe nach /mnt/dentvet eingehängt (einrichten.sh). Darin liegen studyDentVet.db (SQLite) und je
Vorgang ein Ordner <Datum>/<Uhrzeit>.<Nr> mit DXnnnnn.fpd (Rohdaten), DXnnnnn_P.fpd (bearbeitet), _S.fpd (klein)
und .thm (Vorschau). Das Format ist eigener Aufbau, kein DICOM: 256 Byte Kopf (Magic "\\0dpf", Breite/Höhe als
uint32 LE ab Byte 8), danach uint16 LE (14 Bit). .thm: 40 Byte Kopf, danach 8 Bit.

Darstellung wie in DentVet: _P.fpd auf das Fenster imaProcess.wMin..wMax skalieren, Kontrastkurve imaProcess.lut
anwenden, umkehren (hoher Wert = dunkel) und nach Scanrichtung (ima.flBeg/flDir) spiegeln. Die Ausrichtung wird
gegen die .thm-Vorschau geprüft (Korrelation ~0,99), nur wenn die nicht eindeutig ist, gilt die feste Tabelle.

Zu jeder Aufnahme entsteht außerdem eine DICOM-Datei (--dicom-ziel/<DentVet-ID>/<Untersuchung>_DXnnnnn.dcm, 16 Bit,
gleiche Darstellung wie das JPG), das Memo nennt sie in der ersten Zeile "DICOM: <pfad>" -> Karteikarte bietet
"In Weasis öffnen" an. Schon übernommenen Aufnahmen ohne DICOM (Memo-Zeile fehlt oder Datei fehlt) wird sie bei
jedem Lauf nachgetragen (UPDATE des Memos, JPG und Zuordnung bleiben).

Übernommen werden nur Aufnahmen, die in DentVet nicht gelöscht sind (ima.trash = 0) und wirklich aufgenommen wurden
(ima.acquired = 1). Das Skript kann beliebig oft laufen: Aufnahmen, deren JPG-Dateiname
(dentvet_<Untersuchung JJJJMMTThhmmss>_DXnnnnn.jpg) schon in vs_roentgen steht, werden übersprungen.

Zuordnung (DentVet-Patienten-ID wird von Hand getippt, soll vs_patient.pat_ident entsprechen, z. B. BELLO_12345).
Zusätzlich wird der Besitzername geprüft (die Tierart von DentVet ist nur die gewählte Zahnschema-Vorlage Hund/Katze
und taugt nicht zum Abgleich):
  A  pat_ident == Patienten-ID und Besitzer passt
  B  Zahl in der ID ist eine patient_id, Tiername und Besitzer passen
  C  Tiername + Besitzer (oder Tiername + Behandlung am Aufnahmetag) eindeutig    -> memo "bitte prüfen"
  D  ID/Zahl zeigt auf einen Patienten, der Tiername weicht ab, der Besitzer passt   -> memo "bitte prüfen"
  X  nicht zuordenbar oder ID zeigt auf ein Tier mit anderem Besitzer -> nicht übernommen, nur Prüfliste
  M  von Hand zugeordnet (Extras -> Röntgenbilder-Import, Datei --zuordnung, Schlüssel = DentVet pat.id);
     patient_id 0 heißt "nicht übernehmen" (Aufnahmen verschwinden aus der Liste "Ohne Zuordnung")
Behandlung: erste Behandlung des Patienten am Aufnahmetag, sonst neue Behandlung "Röntgen (Import)".

Aufruf:
  python3 import.py --testlauf ZIELORDNER   JPGs nach ZIELORDNER, SQL + Prüfliste, DB unverändert
  python3 import.py                         echter Lauf (JPGs nach datadir, SQL wird ausgeführt)
  --quelle ORDNER, --patient BELLO_12345,..., --db vetsoft_neu, --container NAME
"""
import os, re, sys, csv, json, shutil, sqlite3, tempfile, argparse, datetime, difflib, subprocess, unicodedata

HOME = os.path.expanduser('~')
REPO = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))  # Wurzel des VetSoft-Repos
WERKZEUG = os.environ.get('ROENTGEN_WERKZEUG', f'{HOME}/roentgen')  # Ordner mit km2dicom-lib/ (numpy, pillow, pydicom)

ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
ap.add_argument('--quelle', default='/mnt/dentvet', help='DentVet-Ordner "Database" (mit studyDentVet.db)')
ap.add_argument('--datadir', default=f'{REPO}/vs/vsdata/int_data')
ap.add_argument('--dicom-ziel', default=f'{HOME}/Dokumente/DICOM-DentVet',
                help='hierhin die DICOM-Dateien (nicht ins Web-Verzeichnis, Patientendaten)')
ap.add_argument('--werkzeug', default=WERKZEUG, help='Ordner mit km2dicom-lib/ (numpy, pillow, pydicom), falls nicht systemweit')
ap.add_argument('--container', default=os.environ.get('VS_PG_CONTAINER'), help='Postgres-Container (Standard: erster *-postgres-praxis-1)')
ap.add_argument('--db', default='vetsoft_neu')
ap.add_argument('--testlauf', metavar='ORDNER', help='JPGs hierhin, DB nicht ändern')
ap.add_argument('--protokoll', metavar='ORDNER', help='Prüfliste/SQL hierhin (Standard: Testordner bzw. ~/Dokumente/Roentgen-Import)')
ap.add_argument('--patient', help='nur diese DentVet-Patienten-IDs, z. B. BELLO_12345,MIEZE_23456')
ap.add_argument('--zuordnung', default=f'{REPO}/vs/vsdata/roentgen/dentvet-zuordnung.json',
                help='Zuordnungen von Hand (JSON, geschrieben von Extras -> Röntgenbilder-Import)')
ap.add_argument('--offen-json', metavar='DATEI', help='Aufnahmen ohne Zuordnung als JSON hierhin (für Extras -> Röntgenbilder-Import)')
ap.add_argument('--leer-liste', default=f'{HOME}/Dokumente/Roentgen-Import/dentvet-leer.txt',
                help='Dateinamen leerer Aufnahmen, die nicht erneut geprüft werden')
ap.add_argument('--max', type=int, default=0, help='höchstens so viele Aufnahmen pro Lauf (0 = alle)')
a = ap.parse_args()

sys.dont_write_bytecode = True
for lib in (f'{a.werkzeug}/km2dicom-lib',):
    if os.path.isdir(lib):
        sys.path.append(lib)
import numpy as np          # noqa: E402
from PIL import Image      # noqa: E402

JPEG_QUALITAET = 92
# Ausrichtung je (flBeg, flDir): k = Anzahl 90°-Drehungen (0-3) + 4 bei vorherigem Spiegeln links/rechts.
# Aus 60 Stichproben gegen die .thm-Vorschau bestimmt; andere Kombinationen werden per Vorschau erkannt.
AUSRICHTUNG = {(0, 3): 6, (2, 1): 4, (1, 0): 7, (3, 2): 5}


def fehler(msg, code=1):
    print(msg, file=sys.stderr)
    sys.exit(code)


def psql(sql, *, rows=True):
    r = subprocess.run(['docker', 'exec', '-i', a.container, 'psql', '-U', 'postgres', '-d', a.db,
                        '-v', 'ON_ERROR_STOP=1', '-AtF', '\t'] + ([] if rows else ['-q']),
                       input=sql, capture_output=True, text=True)
    if r.returncode:
        fehler(f'psql-Fehler:\n{r.stderr}')
    return [l.split('\t') for l in r.stdout.splitlines() if l] if rows else r.stdout


if not a.container:
    r = subprocess.run(['docker', 'ps', '--format', '{{.Names}}'], capture_output=True, text=True)
    namen = [n for n in r.stdout.split() if n.endswith('-postgres-praxis-1')]
    if not namen:
        fehler('Kein Postgres-Container gefunden (--container NAME angeben).')
    a.container = namen[0]


def norm(s):
    s = unicodedata.normalize('NFKD', (s or '').lower())
    return re.sub(r'[^a-z0-9]', '', ''.join(c for c in s if not unicodedata.combining(c)))


def name_passt(a_, b_):
    x, y = norm(a_), norm(b_)
    return bool(x and y) and (x == y or x in y or y in x or difflib.SequenceMatcher(None, x, y).ratio() >= 0.8)


def _woerter(s):
    return [norm(t) for t in re.split(r'[\s,/;&\-]+', s or '') if len(norm(t)) >= 3]


def besitzer_passt(vs_name, dv_name):
    """VetSoft-Besitzer (Nachname, auch "A/B") gegen DentVet-"Nachname Vorname". Fehlt eine Seite, gilt es als passend."""
    x, y = _woerter(vs_name), _woerter(dv_name)
    if not x or not y:
        return True
    return any(i == j or difflib.SequenceMatcher(None, i, j).ratio() >= 0.8 for i in x for j in y)


def q(v):
    return 'NULL' if v is None else "'" + str(v).replace("'", "''") + "'"


# --- DentVet-Datenbank (Kopie, die Original-DB ist auf dem Windows-Rechner ggf. gerade in Benutzung) ----
db_quelle = os.path.join(a.quelle, 'studyDentVet.db')
if not os.access(db_quelle, os.R_OK):
    fehler(f'{db_quelle} nicht lesbar - ist die DentVet-Freigabe eingehängt?', 2)
tmp = tempfile.mkdtemp(prefix='dentvet-')
try:
    shutil.copy(db_quelle, os.path.join(tmp, 'study.db'))
    sq = sqlite3.connect(f'file:{os.path.join(tmp, "study.db")}?mode=ro', uri=True)
    nur_pat = {p.strip().upper() for p in a.patient.split(',')} if a.patient else None
    dv_zeilen = sq.execute("""
        SELECT ima.id, ima.path, ima.acqdt, ima.flBeg, ima.flDir, p.wMin, p.wMax, p.lut,
               st.studt, pat.patId, pat.name, pat.ownerName, pat.id
        FROM ima JOIN imaProcess p ON p.imaId = ima.id
                 JOIN ser ON ser.id = ima.serId JOIN stu st ON st.id = ser.stuId JOIN pat ON pat.id = st.patId
        WHERE ima.acquired = 1 AND ima.trash = 0 ORDER BY st.studt, ima.instn""").fetchall()
    sq.close()
except sqlite3.DatabaseError as e:
    fehler(f'DentVet-Datenbank gerade nicht lesbar ({e}) - nächster Versuch beim nächsten Lauf.', 2)
finally:
    shutil.rmtree(tmp, ignore_errors=True)

# --- VetSoft-Datenbank lesen -------------------------------------------------------------------
patient, per_ident, per_name = {}, {}, {}
for pid, ident, name, besitzer in psql(
        "SELECT p.patient_id, coalesce(p.pat_ident,''), coalesce(p.name,''), coalesce(b.name,'') "
        "FROM vs_patient p LEFT JOIN vs_besitzer b USING (besitzer_id)"):
    pid = int(pid)
    patient[pid] = (ident, name, besitzer)
    if ident:
        per_ident.setdefault(ident.upper(), []).append(pid)
    per_name.setdefault(norm(name), []).append(pid)
behandlung = {}  # (patient_id, datum) -> erste behandlung_id
for pid, d, bid in psql("SELECT patient_id, datum, behandlung_id FROM vs_behandlung WHERE datum IS NOT NULL ORDER BY behandlung_id"):
    behandlung.setdefault((int(pid), d), int(bid))
schon_da = {}  # JPG-Name -> DICOM-Pfad aus dem Memo ('' = keiner)
for fn, dcm in psql("SELECT filename, coalesce(substring(memo from '(?:^|\\n)DICOM: ([^\\n]*\\.dcm)'), '') "
                    "FROM vs_roentgen WHERE filename LIKE 'dentvet\\_%'"):
    schon_da[fn] = dcm
pat_am_tag = {}
for (pid, d) in behandlung:
    pat_am_tag.setdefault(d, set()).add(pid)

_zuordnung_cache = {}
try:
    von_hand = json.load(open(a.zuordnung, encoding='utf-8')).get('zuordnungen', {}) if os.path.exists(a.zuordnung) else {}
except (OSError, ValueError) as e:
    print(f'Zuordnungsdatei {a.zuordnung} nicht lesbar ({e}) - wird ignoriert.', file=sys.stderr)
    von_hand = {}


def zuordnen(dv_id, name, besitzer, datum):
    """-> (klasse, patient_id|None, hinweis)"""
    key = (dv_id, datum)
    if key in _zuordnung_cache:
        return _zuordnung_cache[key]
    treffer = per_ident.get(dv_id.upper(), [])
    kand = treffer[0] if len(treffer) == 1 else None
    klasse = 'A'
    if not kand:
        kand = next((int(n) for n in re.findall(r'\d+', dv_id) if 4 <= len(n) <= 5 and int(n) in patient), None)
        klasse = 'B'
    if kand and name_passt(name or dv_id.split('_')[0], patient[kand][1]) and besitzer_passt(patient[kand][2], besitzer):
        res = (klasse, kand, '')
    else:
        passend = [p for p in per_name.get(norm(name), []) if besitzer_passt(patient[p][2], besitzer) and norm(besitzer)]
        am_tag = [p for p in per_name.get(norm(name), []) if p in pat_am_tag.get(datum, ())]
        if len(passend) == 1:
            res = ('C', passend[0], f'über Tiername + Besitzer zugeordnet (DentVet-ID {dv_id}, Besitzer {besitzer})')
        elif len(passend) > 1 and len([p for p in passend if p in am_tag]) == 1:
            res = ('C', [p for p in passend if p in am_tag][0],
                   f'über Tiername + Besitzer + Behandlung am {datum} zugeordnet (DentVet-ID {dv_id})')
        elif not norm(besitzer) and len(am_tag) == 1:
            res = ('C', am_tag[0], f'über Tiername + Behandlung am {datum} zugeordnet (DentVet-ID {dv_id})')
        elif kand and besitzer_passt(patient[kand][2], besitzer):
            p = patient[kand]
            res = ('D', kand, f'DentVet: {dv_id} / {name}, in VetSoft heißt {kand} „{p[1]}“ (Besitzer passt)')
        elif kand:
            p = patient[kand]
            res = ('X', None, f'Besitzer weicht ab: DentVet {dv_id} / {name} / {besitzer or "-"}, '
                              f'VetSoft {kand} „{p[1]}“ / {p[2] or "-"}')
        else:
            res = ('X', None, 'mehrere Tiere dieses Namens' if len(per_name.get(norm(name), [])) > 1 else 'kein Patient gefunden')
    _zuordnung_cache[key] = res
    return res


# --- Bilder ------------------------------------------------------------------------------------
def lade_fpd(pfad):
    b = open(pfad, 'rb').read()
    if b[1:4] != b'dpf':
        raise ValueError('kein FPD-Bild')
    w, h = np.frombuffer(b[8:16], dtype='<u4')
    if len(b) < 256 + int(w) * int(h) * 2:
        raise ValueError('unvollständig (wird noch geschrieben?)')
    return np.frombuffer(b[256:256 + int(w) * int(h) * 2], dtype='<u2').reshape(int(h), int(w))


def lade_thm(pfad):
    b = open(pfad, 'rb').read()
    w, h = np.frombuffer(b[8:16], dtype='<u4')
    return np.frombuffer(b[40:40 + int(w) * int(h)], dtype=np.uint8).reshape(int(h), int(w))


def orient(x, k):
    return np.rot90(x[:, ::-1] if k >= 4 else x, k % 4)


def verkleinern(x, shape):
    im = Image.fromarray((np.clip(x, 0, 1) * 255).astype(np.uint8)).resize((shape[1], shape[0]), Image.BILINEAR)
    return np.asarray(im).astype(np.float32)


def korr(x, y):
    x, y = x - x.mean(), y - y.mean()
    d = np.sqrt((x * x).sum() * (y * y).sum())
    return float((x * y).sum() / d) if d > 0 else 0.0


def kurve(lut):
    v = [float(t) for t in (lut or '').split(',') if t.strip()]
    return (v[0::2], v[1::2]) if len(v) >= 4 else None


class Leer(Exception):
    pass


def berechne_bild(basis, wmin, wmax, lut, flbeg, fldir):
    """-> (Bild 0..1 wie in DentVet: hell = dicht, Ausrichtung geprüft: bool)."""
    p = lade_fpd(basis + '_P.fpd')
    d = np.clip((p.astype(np.float32) - wmin) / max(wmax - wmin, 1), 0, 1)
    k = kurve(lut)
    if k:
        d = np.interp(d, k[0], k[1]).astype(np.float32)
    h, w = d.shape
    mitte = d[h // 5:h - h // 5:4, w // 5:w - w // 5:4]
    if np.percentile(mitte, 95) - np.percentile(mitte, 5) < 0.1:
        raise Leer('Aufnahme ohne Bildinhalt (leere bzw. unbelichtete Platte)')
    ok, richtung = False, AUSRICHTUNG.get((flbeg, fldir))
    try:
        t = lade_thm(basis + '.thm')
        klein = verkleinern(d, (max(t.shape[0] * 2, 8), max(t.shape[1] * 2, 8))) / 255.0
        beste = None
        for r in range(8):
            o = orient(klein, r)
            if abs(o.shape[0] / o.shape[1] - t.shape[0] / t.shape[1]) > 0.1:
                continue
            c = korr(255 - verkleinern(o, t.shape), t.astype(np.float32))
            if beste is None or c > beste[0]:
                beste = (c, r)
        if beste and beste[0] > 0.9:
            richtung, ok = beste[1], True
    except Exception:
        pass
    if richtung is None:
        richtung = 6
    return 1 - np.clip(orient(d, richtung), 0, 1), ok


def schreibe_jpg(bild, ziel):
    img = Image.fromarray((bild * 255 + 0.5).astype(np.uint8))
    img.save(ziel, quality=JPEG_QUALITAET, optimize=True)
    os.chmod(ziel, 0o644)


DX_INTRAORAL = '1.2.840.10008.5.1.4.1.1.1.3'  # Digital Intra-Oral X-Ray Image Storage - For Presentation


def dicom_pfad(r):
    ordner = re.sub(r'[^A-Za-z0-9._-]+', '_', r['dv_id'] or f"DentVet_{r['dv_pat']}").strip('_') or 'unbekannt'
    return os.path.join(a.dicom_ziel, ordner, f"{re.sub(r'[^0-9]', '', r['studt'])[:14]}_{r['nr']}.dcm")


def schreibe_dicom(bild, r, pfad):
    """Bild wie im JPG (MONOCHROME2, 12 Bit), UIDs fest aus Untersuchung + Aufnahme abgeleitet."""
    from pydicom.dataset import Dataset, FileMetaDataset
    from pydicom.uid import ExplicitVRLittleEndian, generate_uid
    stu = re.sub(r'[^0-9]', '', r['studt'])[:14]
    sop = generate_uid(entropy_srcs=['dentvet', stu, r['nr']])
    meta = FileMetaDataset()
    meta.MediaStorageSOPClassUID = DX_INTRAORAL
    meta.MediaStorageSOPInstanceUID = sop
    meta.TransferSyntaxUID = ExplicitVRLittleEndian
    meta.ImplementationClassUID = generate_uid(entropy_srcs=['dentvet-import'])
    meta.ImplementationVersionName = 'DENTVET2DCM_1'
    ds = Dataset()
    ds.file_meta = meta
    ds.SpecificCharacterSet = 'ISO_IR 100'
    ds.SOPClassUID = DX_INTRAORAL
    ds.SOPInstanceUID = sop
    ds.StudyInstanceUID = generate_uid(entropy_srcs=['dentvet-study', str(r['dv_pat']), stu])
    ds.SeriesInstanceUID = generate_uid(entropy_srcs=['dentvet-series', str(r['dv_pat']), stu])
    ds.Modality = 'IO'
    ds.ConversionType = 'WSD'
    ds.ImageType = ['DERIVED', 'PRIMARY']
    ds.SeriesDescription = 'Zahnröntgen (QuantorDentVet)'
    ds.SeriesNumber = 1
    ds.InstanceNumber = int(re.sub(r'\D', '', r['nr']) or 0)
    ds.Manufacturer = 'Eickemeyer'
    ds.ManufacturerModelName = 'FireCR Dental / QuantorDentVet (konvertiert)'
    ds.PatientName = r['dv_name'] or r['dv_id'] or 'unbekannt'
    ds.PatientID = r['dv_id'] or f"DENTVET_{r['dv_pat']}"
    ds.PatientBirthDate = ''
    ds.PatientSex = ''
    ds.ResponsiblePerson = r['dv_besitzer']
    ds.StudyID = stu[-16:]
    ds.AccessionNumber = ''
    ds.ReferringPhysicianName = ''
    try:
        st = datetime.datetime.fromisoformat(r['studt'][:19])
        ds.StudyDate, ds.StudyTime = st.strftime('%Y%m%d'), st.strftime('%H%M%S')
        ds.ContentDate, ds.ContentTime = ds.StudyDate, ds.StudyTime
    except ValueError:
        pass
    ds.ImageComments = f"QuantorDentVet Untersuchung {r['studt']}, Aufnahme {r['nr']} (_P.fpd, Fenster + Kurve wie DentVet)"
    ds.Rows, ds.Columns = bild.shape
    ds.SamplesPerPixel = 1
    ds.PhotometricInterpretation = 'MONOCHROME2'
    ds.BitsAllocated, ds.BitsStored, ds.HighBit, ds.PixelRepresentation = 16, 12, 11, 0
    ds.WindowCenter, ds.WindowWidth = '2048', '4096'
    ds.PixelData = (bild * 4095 + 0.5).astype('<u2').tobytes()
    os.makedirs(os.path.dirname(pfad), exist_ok=True)
    tmp = pfad + '.part'
    ds.save_as(tmp, enforce_file_format=True)
    os.chmod(tmp, 0o644)
    os.replace(tmp, pfad)


leer_bekannt = set(open(a.leer_liste, encoding='utf-8').read().split()) if os.path.exists(a.leer_liste) else set()
neu_leer = []
aufnahmen = []
nachtrag = []  # schon in VetSoft, DICOM fehlt
for (iid, pfad, acqdt, flb, fld, wmin, wmax, lut, studt, dv_id, name, besitzer, dv_pat) in dv_zeilen:
    dv_id = (dv_id or '').strip()
    if nur_pat and dv_id.upper() not in nur_pat:
        continue
    if 'Database\\' not in pfad:
        continue
    rel = pfad.split('Database\\', 1)[1].replace('\\', '/')
    dx = os.path.basename(rel)                      # DX00006
    jpg = f"dentvet_{re.sub(r'[^0-9]', '', studt)[:14]}_{dx}.jpg"
    if jpg in leer_bekannt:
        continue
    if jpg in schon_da:
        if a.testlauf or (schon_da[jpg] and os.path.exists(schon_da[jpg])):
            continue
        nachtrag.append(dict(nr=dx, dv_pat=dv_pat, basis=os.path.join(a.quelle, rel), jpg=jpg, studt=studt, dv_id=dv_id,
                             dv_name=name or '', dv_besitzer=besitzer or '', wmin=wmin, wmax=wmax, lut=lut, flb=flb, fld=fld))
        continue
    datum = (acqdt or studt)[:10]
    klasse, pid, hinweis = zuordnen(dv_id, name, besitzer, datum)
    hand = von_hand.get(str(dv_pat))
    if klasse == 'X' and hand:
        hpid = int(hand.get('patient_id') or 0)
        if hpid == 0:
            continue                                # von Hand: nicht übernehmen
        if hpid in patient:
            klasse, pid = 'M', hpid
            hinweis = f"von Hand zugeordnet am {hand.get('am', '')} ({hand.get('von', '')})".replace(' ()', '')
    aufnahmen.append(dict(nr=dx, dv_pat=dv_pat, basis=os.path.join(a.quelle, rel), jpg=jpg, datum=datum, studt=studt, dv_id=dv_id,
                          dv_name=name or '', dv_besitzer=besitzer or '', klasse=klasse, patient_id=pid, hinweis=hinweis,
                          wmin=wmin, wmax=wmax, lut=lut, flb=flb, fld=fld))
if a.max:
    aufnahmen = aufnahmen[:a.max]

if a.offen_json and not a.testlauf:
    offen = [dict(nr=r['nr'], datum=r['datum'], ip_id=r['dv_id'], ip_name=r['dv_name'], grund=r['hinweis'],
                  dicom='DentVet ' + r['studt'], quelle='dentvet',
                  dv_pat=r['dv_pat'], dv_besitzer=r['dv_besitzer']) for r in aufnahmen if r['klasse'] == 'X']
    with open(a.offen_json + '.tmp', 'w', encoding='utf-8') as fh:
        json.dump({'stand': datetime.datetime.now().isoformat(timespec='seconds'), 'aufnahmen': offen}, fh, ensure_ascii=False)
    os.chmod(a.offen_json + '.tmp', 0o664)
    os.replace(a.offen_json + '.tmp', a.offen_json)


def dicom_nachtragen():
    """DICOM für schon übernommene Aufnahmen schreiben und Memo-Zeile setzen."""
    if not nachtrag:
        return
    sql, fehl = ['BEGIN;'], 0
    for i, r in enumerate(nachtrag, 1):
        try:
            bild, _ = berechne_bild(r['basis'], r['wmin'], r['wmax'], r['lut'], r['flb'], r['fld'])
            pfad = dicom_pfad(r)
            schreibe_dicom(bild, r, pfad)
        except Exception as e:
            print(f"DICOM-Fehler {r['jpg']}: {e}", file=sys.stderr)
            fehl += 1
            continue
        sql.append(f"UPDATE vs_roentgen SET memo = {q('DICOM: ' + pfad)} || E'\\n' || "
                   f"regexp_replace(coalesce(memo, ''), '^DICOM: [^\\n]*\\n?', '') WHERE filename = {q(r['jpg'])};")
        if i % 50 == 0:
            print(f'DICOM nachtragen {i}/{len(nachtrag)} …', file=sys.stderr, flush=True)
    sql.append('COMMIT;')
    psql('\n'.join(sql) + '\n', rows=False)
    print(f'DICOM nachgetragen: {len(sql) - 2} (Fehler: {fehl}) in {a.dicom_ziel}')


if not a.testlauf:
    dicom_nachtragen()
if not a.testlauf and not any(r['klasse'] != 'X' for r in aufnahmen):
    print(f'Keine neuen Aufnahmen ({len(aufnahmen)} weiterhin ohne Zuordnung, {len(schon_da)} schon in VetSoft).')
    sys.exit(0)

# --- Ausgabeordner -----------------------------------------------------------------------------
jpg_ordner = a.testlauf or a.datadir
proto = a.protokoll or a.testlauf or f'{HOME}/Dokumente/Roentgen-Import'  # nicht ins Web-Verzeichnis (Patientendaten)
os.makedirs(jpg_ordner, exist_ok=True)
os.makedirs(proto, exist_ok=True)
stempel = datetime.datetime.now().strftime('%Y-%m-%d_%H%M%S')

# --- JPGs --------------------------------------------------------------------------------------
fehlerliste = []
for i, r in enumerate(aufnahmen, 1):
    if r['klasse'] == 'X':
        continue
    ziel = os.path.join(jpg_ordner, r['jpg'])
    try:
        bild, r['ausrichtung_ok'] = berechne_bild(r['basis'], r['wmin'], r['wmax'], r['lut'], r['flb'], r['fld'])
        if not os.path.exists(ziel):
            schreibe_jpg(bild, ziel)
        r['jpg_kb'] = os.path.getsize(ziel) // 1024
        if not a.testlauf:
            r['dicom'] = dicom_pfad(r)
            schreibe_dicom(bild, r, r['dicom'])
    except Leer:
        r['klasse'], r['hinweis'] = 'L', 'leere Aufnahme (kein Bildinhalt)'
        neu_leer.append(r['jpg'])
    except Exception as e:
        r['klasse'], r['hinweis'] = 'X', f'JPG-Fehler: {e}'
        fehlerliste.append(r)
    if i % 50 == 0:
        print(f'{i}/{len(aufnahmen)} …', file=sys.stderr, flush=True)

leere = [r for r in aufnahmen if r['klasse'] == 'L']
aufnahmen = [r for r in aufnahmen if r['klasse'] != 'L']
if neu_leer and not a.testlauf:
    os.makedirs(os.path.dirname(a.leer_liste), exist_ok=True)
    with open(a.leer_liste, 'a', encoding='utf-8') as fh:
        fh.write('\n'.join(neu_leer) + '\n')

# --- SQL ---------------------------------------------------------------------------------------
gruppen = {}  # (patient_id, datum) -> [aufnahmen]
for r in aufnahmen:
    if r['klasse'] != 'X':
        gruppen.setdefault((r['patient_id'], r['datum']), []).append(r)


def memo(r):
    t = (f"DICOM: {r['dicom']}\n" if r.get('dicom') else '') + (f"Quelle: QuantorDentVet, Untersuchung {r['studt']}, Aufnahme {r['nr']}\n"
         f"DentVet Patienten-ID {r['dv_id']}, Name {r['dv_name']}, Besitzer {r['dv_besitzer']}")
    if not r.get('ausrichtung_ok', True):
        t += "\nHinweis: Drehung/Spiegelung des Bildes nicht gegen die DentVet-Vorschau bestätigt"
    if r['klasse'] == 'M':
        t += f"\nZuordnung: {r['hinweis']}"
    return t + (f"\nZuordnung bitte prüfen: {r['hinweis']}" if r['klasse'] in ('C', 'D') else '')


def dxnr(r):
    return int(re.sub(r'\D', '', r['nr']) or 0)


def bezeichnung(r):
    d = datetime.date.fromisoformat(r['datum']).strftime('%d.%m.%Y')
    return f"Zahnröntgen {d} Nr. {dxnr(r)}"[:30]


sql = ['BEGIN;']
for (pid, datum), liste in sorted(gruppen.items(), key=lambda k: (k[0][1], k[0][0])):
    bid = behandlung.get((pid, datum))
    werte = ',\n  '.join(
        f"({q(bezeichnung(r))}, {q('DV-' + str(dxnr(r)))}, {q(r['jpg'])}, {q(memo(r))})" for r in liste)
    for r in liste:
        r['behandlung'] = bid if bid else f'neu: Röntgen (Import) {datum}'
    nicht_da = "WHERE NOT EXISTS (SELECT 1 FROM vs_roentgen x WHERE x.filename = v.filename)"
    if bid:
        sql.append(f"INSERT INTO vs_roentgen (behandlung_id, patient_id, bezeichnung, nummer, filename, memo)\n"
                   f"SELECT {bid}, {pid}, v.* FROM (VALUES\n  {werte}) v(bezeichnung, nummer, filename, memo)\n{nicht_da}\nORDER BY v.filename;")
    else:
        sql.append(f"WITH b AS (INSERT INTO vs_behandlung (patient_id, datum, diagnose, text)\n"
                   f"  SELECT {pid}, {q(datum)}, 'Röntgen (Import)', 'Zahnröntgenbild(er) aus QuantorDentVet übernommen'\n"
                   f"  WHERE NOT EXISTS (SELECT 1 FROM vs_roentgen x WHERE x.filename IN ({', '.join(q(r['jpg']) for r in liste)}))\n"
                   f"  RETURNING behandlung_id)\n"
                   f"INSERT INTO vs_roentgen (behandlung_id, patient_id, bezeichnung, nummer, filename, memo)\n"
                   f"SELECT b.behandlung_id, {pid}, v.* FROM b, (VALUES\n  {werte}) v(bezeichnung, nummer, filename, memo)\n"
                   f"ORDER BY v.filename;")
sql.append('COMMIT;')
sql_datei = os.path.join(proto, f'dentvet-import_{stempel}.sql')
open(sql_datei, 'w', encoding='utf-8').write('\n\n'.join(sql) + '\n')

# --- Prüfliste ---------------------------------------------------------------------------------
pl = os.path.join(proto, f'dentvet-pruefliste_{stempel}.csv')
with open(pl, 'w', newline='', encoding='utf-8-sig') as fh:
    w = csv.writer(fh, delimiter=';')
    w.writerow(['Status', 'Klasse', 'Aufnahme', 'Datum', 'DentVet-ID', 'DentVet-Name', 'DentVet-Besitzer',
                'patient_id', 'VetSoft-Name', 'VetSoft-Besitzer', 'pat_ident', 'Behandlung', 'JPG', 'JPG-KB', 'Hinweis'])
    status = {'A': 'ok', 'B': 'ok', 'C': 'prüfen', 'D': 'prüfen', 'X': 'NICHT übernommen', 'M': 'ok (von Hand)'}
    for r in sorted(aufnahmen, key=lambda r: ('XDCBAM'.index(r['klasse']), r['studt'], r['nr'])):
        p = patient.get(r['patient_id'], ('', '', ''))
        w.writerow([status[r['klasse']], r['klasse'], r['nr'], r['datum'], r['dv_id'], r['dv_name'], r['dv_besitzer'],
                    r['patient_id'] or '', p[1], p[2], p[0], r.get('behandlung', ''),
                    r['jpg'] if r['klasse'] != 'X' else '', r.get('jpg_kb', ''), r['hinweis']])

# --- Zusammenfassung ---------------------------------------------------------------------------
from collections import Counter  # noqa: E402
k = Counter(r['klasse'] for r in aufnahmen)
neu_beh = sum(1 for (pid, d) in gruppen if (pid, d) not in behandlung)
print(f"Aufnahmen neu: {len(aufnahmen)} (schon in VetSoft: {len(schon_da)})")
print(f"  A ID exakt: {k['A']}   B Nummer+Name: {k['B']}   C Name+Besitzer/Datum (prüfen): {k['C']}   "
      f"D weicht ab (prüfen): {k['D']}   M von Hand: {k['M']}   X nicht übernommen: {k['X']}")
print(f"  leere Aufnahmen (übersprungen): {len(leere)}")
print(f"  vs_roentgen-Einträge: {sum(len(v) for v in gruppen.values())}, neue Behandlungen: {neu_beh}, JPG-Fehler: {len(fehlerliste)}")
jpgs = [os.path.join(jpg_ordner, r['jpg']) for r in aufnahmen if r['klasse'] != 'X']
print(f"  JPGs: {len(jpgs)}, {sum(os.path.getsize(j) for j in jpgs if os.path.exists(j)) / 2**20:.0f} MB in {jpg_ordner}")
print(f"Prüfliste: {pl}\nSQL:       {sql_datei}")

if not a.testlauf:
    psql(open(sql_datei, encoding='utf-8').read(), rows=False)
    print('Datenbank aktualisiert.')
else:
    print('TESTLAUF: Datenbank nicht verändert.')
