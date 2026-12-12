#!/usr/bin/python3 -I
"""Röntgenbilder (ImagePilot-DICOM) in VetSoft übernehmen: je Aufnahme ein JPG + vs_roentgen-Eintrag.

Quelle: DICOM-Ordner von km2dicom.py (<Tier>/<Datum>_<Nr>_bearbeitet.dcm). Die DICOMs bleiben dort
liegen, VetSoft bekommt ein JPG (datadir/roentgen_ip<Nr>.jpg) zum Anzeigen, memo verweist auf die .dcm.
JPG-Umwandlung mit fenster()/schreibe_bild() aus km2dicom.py (liegt daneben) -> identisch zum JPG direkt
aus .Img. ImagePilot-Graustufen sind MONOCHROME1 (hoher Wert = dunkel), schreibe_bild() kehrt sie um.

Nur Aufnahmen, deren JPG-Dateiname noch nicht in vs_roentgen steht, werden verarbeitet; das Skript
kann also beliebig oft (z. B. per Cron nach km2dicom.py) laufen.

Zuordnung (ImagePilot-PatientID wird in ImagePilot von Hand eingetippt):
  A  PatientID == vs_patient.pat_ident (eindeutig)
  B  Zahl in der ID ist eine patient_id und der Tiername passt
  C  Tiername + Behandlung am Aufnahmetag eindeutig (ID fehlt/falsch)      -> memo "bitte prüfen"
  D  Zahl ist eine patient_id, Tiername weicht ab, kein besserer Treffer  -> memo "bitte prüfen"
  X  nicht zuordenbar -> nur Prüfliste
Behandlung: erste Behandlung des Patienten am Aufnahmetag, sonst neue Behandlung "Röntgen (Import)".

Aufruf:
  python3 import.py --testlauf ZIELORDNER   JPGs nach ZIELORDNER, SQL + Prüfliste, DB unverändert
  python3 import.py                         echter Lauf (JPGs nach datadir, SQL wird ausgeführt)
  python3 import.py --jpg-erneuern          JPGs aller schon übernommenen Aufnahmen neu schreiben
"""
import os, re, sys, csv, glob, argparse, datetime, difflib, subprocess, unicodedata

HOME = os.path.expanduser('~')
REPO = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))  # Wurzel des VetSoft-Repos
WERKZEUG = os.environ.get('ROENTGEN_WERKZEUG', f'{HOME}/roentgen')  # Ordner mit km2dicom-lib/

ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
ap.add_argument('--dicom', default=f'{HOME}/Dokumente/DICOM')
ap.add_argument('--datadir', default=f'{REPO}/vs/vsdata/int_data')
ap.add_argument('--werkzeug', default=WERKZEUG, help='Ordner mit km2dicom-lib/ (numpy, pydicom, pillow)')
ap.add_argument('--container', default=os.environ.get('VS_PG_CONTAINER'), help='Postgres-Container (Standard: erster *-postgres-praxis-1)')
ap.add_argument('--db', default='vetsoft_neu')
ap.add_argument('--testlauf', metavar='ORDNER', help='JPGs hierhin, DB nicht ändern')
ap.add_argument('--protokoll', metavar='ORDNER', help='Prüfliste/SQL hierhin (Standard: Testordner bzw. ~/Dokumente/Roentgen-Import)')
ap.add_argument('--nur', help='nur diese ImagePilot-Nummern, z. B. 1127,1541')
ap.add_argument('--offen-json', metavar='DATEI', help='Aufnahmen ohne Zuordnung als JSON hierhin (für Extras -> Röntgenbilder-Import)')
ap.add_argument('--jpg-erneuern', action='store_true', help='JPGs schon übernommener Aufnahmen überschreiben, DB unverändert')
a = ap.parse_args()

sys.dont_write_bytecode = True  # kein __pycache__ in der Repo-Wurzel durch km2dicom.py
sys.path.insert(0, f'{a.werkzeug}/km2dicom-lib')
sys.path.insert(1, os.path.dirname(os.path.abspath(__file__)))  # km2dicom.py aus dem Repo
import numpy as np  # noqa: E402
import pydicom      # noqa: E402
import km2dicom     # noqa: E402  (fenster, schreibe_bild)


def psql(sql, *, rows=True):
    r = subprocess.run(['docker', 'exec', '-i', a.container, 'psql', '-U', 'postgres', '-d', a.db,
                        '-v', 'ON_ERROR_STOP=1', '-AtF', '\t'] + ([] if rows else ['-q']),
                       input=sql, capture_output=True, text=True)
    if r.returncode:
        sys.exit(f'psql-Fehler:\n{r.stderr}')
    return [l.split('\t') for l in r.stdout.splitlines() if l] if rows else r.stdout


if not a.container:
    r = subprocess.run(['docker', 'ps', '--format', '{{.Names}}'], capture_output=True, text=True)
    namen = [n for n in r.stdout.split() if n.endswith('-postgres-praxis-1')]
    if not namen:
        sys.exit('Kein Postgres-Container gefunden (--container NAME angeben).')
    a.container = namen[0]


def norm(s):
    s = unicodedata.normalize('NFKD', (s or '').lower())
    return re.sub(r'[^a-z0-9]', '', ''.join(c for c in s if not unicodedata.combining(c)))


def name_passt(a_, b_):
    x, y = norm(a_), norm(b_)
    return bool(x and y) and (x == y or x in y or y in x or difflib.SequenceMatcher(None, x, y).ratio() >= 0.8)


def q(v):
    return 'NULL' if v is None else "'" + str(v).replace("'", "''") + "'"


# --- Datenbank lesen -------------------------------------------------------------------------
patient, per_ident, per_name = {}, {}, {}
for pid, ident, name in psql("SELECT patient_id, coalesce(pat_ident,''), coalesce(name,'') FROM vs_patient"):
    pid = int(pid)
    patient[pid] = (ident, name)
    if ident:
        per_ident.setdefault(ident.upper(), []).append(pid)
    per_name.setdefault(norm(name), []).append(pid)
behandlung = {}  # (patient_id, datum) -> erste behandlung_id
for pid, d, bid in psql("SELECT patient_id, datum, behandlung_id FROM vs_behandlung WHERE datum IS NOT NULL ORDER BY behandlung_id"):
    behandlung.setdefault((int(pid), d), int(bid))
schon_da = {r[0] for r in psql("SELECT filename FROM vs_roentgen WHERE filename LIKE 'roentgen_ip%'")}
pat_am_tag = {}
for (pid, d) in behandlung:
    pat_am_tag.setdefault(d, set()).add(pid)


def zuordnen(pid_str, name, datum):
    """-> (klasse, patient_id|None, hinweis)"""
    treffer = per_ident.get(pid_str.upper(), [])
    if len(treffer) == 1:
        return 'A', treffer[0], ''
    nummer_pid = next((int(n) for n in re.findall(r'\d+', pid_str) if 4 <= len(n) <= 5 and int(n) in patient), None)
    if nummer_pid and name_passt(name or pid_str.split('_')[0], patient[nummer_pid][1]):
        return 'B', nummer_pid, ''
    am_tag = [p for p in per_name.get(norm(name), []) if p in pat_am_tag.get(datum, ())]
    if len(am_tag) == 1:
        return 'C', am_tag[0], f'über Tiername + Behandlung am {datum} zugeordnet (ImagePilot-ID {pid_str})'
    if nummer_pid:
        return 'D', nummer_pid, f'ImagePilot: {pid_str} / {name}, in VetSoft heißt {nummer_pid} „{patient[nummer_pid][1]}“'
    return 'X', None, ('mehrere Tiere dieses Namens mit Behandlung am Tag' if am_tag else 'kein Patient gefunden')


def schreibe_jpg(dcm, ziel):
    ds = pydicom.dcmread(dcm)
    pi = str(ds.get('PhotometricInterpretation', ''))
    altlast = pi == 'MONOCHROME2' and 'ImagePilot (konvertiert)' in str(ds.get('ManufacturerModelName', ''))
    if pi != 'MONOCHROME1' and not altlast:  # schreibe_bild() geht von MONOCHROME1 aus
        raise ValueError(f'unerwartete Graustufen-Art {pi}')
    km2dicom.schreibe_bild(ziel, ds.pixel_array, 'jpg')
    os.chmod(ziel, 0o644)


if a.jpg_erneuern:
    n = 0
    for f in sorted(glob.glob(f'{a.dicom}/*/*_bearbeitet.dcm')):
        m = re.match(r'\d{4}-\d{2}-\d{2}_(\d+)_bearbeitet\.dcm$', os.path.basename(f))
        if m and f'roentgen_ip{m[1]}.jpg' in schon_da:
            schreibe_jpg(f, os.path.join(a.datadir, f'roentgen_ip{m[1]}.jpg'))
            n += 1
    print(f'{n} von {len(schon_da)} JPGs neu geschrieben in {a.datadir}')
    sys.exit(0 if n == len(schon_da) else 1)

# --- Aufnahmen sammeln ---------------------------------------------------------------------
nur = {int(n) for n in a.nur.split(',')} if a.nur else None
aufnahmen = []
for f in sorted(glob.glob(f'{a.dicom}/*/*_bearbeitet.dcm')):
    m = re.match(r'(\d{4}-\d{2}-\d{2})_(\d+)_bearbeitet\.dcm$', os.path.basename(f))
    if not m or (nur and int(m[2]) not in nur):
        continue
    nr = int(m[2])
    jpg = f'roentgen_ip{nr}.jpg'
    if jpg in schon_da:
        continue
    ds = pydicom.dcmread(f, stop_before_pixels=True)
    d = str(ds.get('StudyDate', '') or '')
    datum = f'{d[:4]}-{d[4:6]}-{d[6:8]}' if len(d) == 8 else m[1]
    pid_str, name = str(ds.get('PatientID', '')).strip(), str(ds.get('PatientName', '')).strip()
    klasse, pid, hinweis = zuordnen(pid_str, name, datum)
    aufnahmen.append(dict(nr=nr, datei=f, jpg=jpg, datum=datum, ip_id=pid_str, ip_name=name,
                          klasse=klasse, patient_id=pid, hinweis=hinweis))
nicht_dcm = sorted(glob.glob(f'{a.dicom}/ohne_Zuordnung/*'))
if a.offen_json and not a.testlauf:
    import json  # noqa: E402
    offen = [dict(nr=r['nr'], datum=r['datum'], ip_id=r['ip_id'], ip_name=r['ip_name'], grund=r['hinweis'],
                  dicom=os.path.relpath(r['datei'], a.dicom)) for r in aufnahmen if r['klasse'] == 'X']
    with open(a.offen_json + '.tmp', 'w', encoding='utf-8') as fh:
        json.dump({'stand': datetime.datetime.now().isoformat(timespec='seconds'), 'aufnahmen': offen}, fh, ensure_ascii=False)
    os.chmod(a.offen_json + '.tmp', 0o664)
    os.replace(a.offen_json + '.tmp', a.offen_json)
if not a.testlauf and not any(r['klasse'] != 'X' for r in aufnahmen):  # Job-Lauf ohne Neues: keine Dateien
    print(f'Keine neuen Aufnahmen ({len(aufnahmen)} weiterhin ohne Zuordnung, {len(schon_da)} schon in VetSoft).')
    sys.exit(0)

# --- Ausgabeordner -----------------------------------------------------------------------------
jpg_ordner = a.testlauf or a.datadir
proto = a.protokoll or a.testlauf or f'{HOME}/Dokumente/Roentgen-Import'  # nicht ins Web-Verzeichnis (Patientendaten)
os.makedirs(jpg_ordner, exist_ok=True)
os.makedirs(proto, exist_ok=True)
stempel = datetime.datetime.now().strftime('%Y-%m-%d_%H%M%S')

# --- JPGs --------------------------------------------------------------------------------------
fehler = []
for i, r in enumerate(aufnahmen, 1):
    if r['klasse'] == 'X':
        continue
    ziel = os.path.join(jpg_ordner, r['jpg'])
    try:
        if not os.path.exists(ziel):
            schreibe_jpg(r['datei'], ziel)
        r['jpg_kb'] = os.path.getsize(ziel) // 1024
    except Exception as e:
        r['klasse'], r['hinweis'] = 'X', f'JPG-Fehler: {e}'
        fehler.append(r)
    if i % 100 == 0:
        print(f'{i}/{len(aufnahmen)} …', file=sys.stderr, flush=True)

# --- SQL ---------------------------------------------------------------------------------------
gruppen = {}  # (patient_id, datum) -> [aufnahmen]
for r in aufnahmen:
    if r['klasse'] != 'X':
        gruppen.setdefault((r['patient_id'], r['datum']), []).append(r)


def memo(r):
    t = f"DICOM: {r['datei']}\nImagePilot-Nr. {r['nr']}, Patienten-ID {r['ip_id']}, Name {r['ip_name']}"
    return t + (f"\nZuordnung bitte prüfen: {r['hinweis']}" if r['klasse'] in ('C', 'D') else '')


sql = ['BEGIN;']
for (pid, datum), liste in sorted(gruppen.items(), key=lambda k: (k[0][1], k[0][0])):
    bid = behandlung.get((pid, datum))
    werte = ',\n  '.join(
        f"({q('Röntgen ImagePilot Nr. ' + str(r['nr']))}, {q(r['nr'])}, {q(r['jpg'])}, {q(memo(r))})" for r in liste)
    for r in liste:
        r['behandlung'] = bid if bid else f'neu: Röntgen (Import) {datum}'
    if bid:
        sql.append(f"INSERT INTO vs_roentgen (behandlung_id, patient_id, bezeichnung, nummer, filename, memo)\n"
                   f"SELECT {bid}, {pid}, v.* FROM (VALUES\n  {werte}) v(bezeichnung, nummer, filename, memo);")
    else:
        sql.append(f"WITH b AS (INSERT INTO vs_behandlung (patient_id, datum, diagnose, text)\n"
                   f"  VALUES ({pid}, {q(datum)}, 'Röntgen (Import)', 'Röntgenbild(er) aus ImagePilot übernommen')\n"
                   f"  RETURNING behandlung_id)\n"
                   f"INSERT INTO vs_roentgen (behandlung_id, patient_id, bezeichnung, nummer, filename, memo)\n"
                   f"SELECT b.behandlung_id, {pid}, v.* FROM b, (VALUES\n  {werte}) v(bezeichnung, nummer, filename, memo);")
sql.append('COMMIT;')
sql_datei = os.path.join(proto, f'roentgen-import_{stempel}.sql')
open(sql_datei, 'w', encoding='utf-8').write('\n\n'.join(sql) + '\n')

# --- Prüfliste ---------------------------------------------------------------------------------
pl = os.path.join(proto, f'pruefliste_{stempel}.csv')
with open(pl, 'w', newline='', encoding='utf-8-sig') as fh:
    w = csv.writer(fh, delimiter=';')
    w.writerow(['Status', 'Klasse', 'ImagePilot-Nr', 'Datum', 'ImagePilot-ID', 'ImagePilot-Name',
                'patient_id', 'VetSoft-Name', 'pat_ident', 'Behandlung', 'JPG', 'JPG-KB', 'Hinweis', 'DICOM'])
    status = {'A': 'ok', 'B': 'ok', 'C': 'prüfen', 'D': 'prüfen', 'X': 'NICHT übernommen'}
    for r in sorted(aufnahmen, key=lambda r: ('XDCBA'.index(r['klasse']), r['nr'])):
        p = patient.get(r['patient_id'], ('', ''))
        w.writerow([status[r['klasse']], r['klasse'], r['nr'], r['datum'], r['ip_id'], r['ip_name'],
                    r['patient_id'] or '', p[1], p[0], r.get('behandlung', ''), r['jpg'] if r['klasse'] != 'X' else '',
                    r.get('jpg_kb', ''), r['hinweis'], r['datei']])
    for f in nicht_dcm:
        w.writerow(['NICHT übernommen', 'X', '', '', '', '', '', '', '', '', '', '', 'Bild ohne Patientendaten (ohne_Zuordnung)', f])

# --- Zusammenfassung ---------------------------------------------------------------------------
from collections import Counter  # noqa: E402
k = Counter(r['klasse'] for r in aufnahmen)
neu_beh = sum(1 for (pid, d) in gruppen if (pid, d) not in behandlung)
print(f"Aufnahmen neu: {len(aufnahmen)} (schon in VetSoft: {len(schon_da)})")
print(f"  A pat_ident exakt: {k['A']}   B Nummer+Name: {k['B']}   C Name+Datum (prüfen): {k['C']}   "
      f"D Name weicht ab (prüfen): {k['D']}   X nicht übernommen: {k['X']} (+{len(nicht_dcm)} ohne Patientendaten)")
print(f"  vs_roentgen-Einträge: {sum(len(v) for v in gruppen.values())}, neue Behandlungen: {neu_beh}, JPG-Fehler: {len(fehler)}")
jpgs = [os.path.join(jpg_ordner, r['jpg']) for r in aufnahmen if r['klasse'] != 'X']
print(f"  JPGs: {len(jpgs)}, {sum(os.path.getsize(j) for j in jpgs if os.path.exists(j)) / 2**20:.0f} MB in {jpg_ordner}")
print(f"Prüfliste: {pl}\nSQL:       {sql_datei}")

if not a.testlauf:
    psql(open(sql_datei, encoding='utf-8').read(), rows=False)
    print('Datenbank aktualisiert.')
else:
    print('TESTLAUF: Datenbank nicht verändert.')
