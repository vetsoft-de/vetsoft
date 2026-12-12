#!/usr/bin/python3 -I
"""Konica Minolta ImagePilot (.Img / .OrgImg) -> DICOM und/oder JPG/PNG, sortiert nach Tier.

Dateiformat (2026-11-14 entschlüsselt; es ist KEINE Verschlüsselung, nur eine Packung):
  "KM" + obere 8 Bit aller Pixel (w*h Bytes, zeilenweise)
       + untere 4 Bit aller Pixel (w*h/2 Bytes, oberes Nibble = früheres Pixel)
  -> 12-Bit-Pixel = (msb << 4) | nibble. Dateigröße = 2 + 1,5 * w * h.
  .Img    = von ImagePilot bearbeitetes Bild (so wie angezeigt)
  .OrgImg = Rohbild des Lesers (40 px größer je Seite, um 180° gedreht)
  Graustufen sind MONOCHROME1: hoher Wert = dunkel (wie Film). DICOM wird so gekennzeichnet,
  JPG/PNG werden umgekehrt. (Bis 16.11.2026 stand fälschlich MONOCHROME2 drin -> Bild vertauscht.)
Maße, UIDs, Datum, Pixelabstand: Header <Nr>.0.ihd / .Orgihd (XML) im Ordner Header.
Tier/Patient: KIMDB-Zuordnung.txt (auf dem ImagePilot-Rechner regelmäßig aus der
  ImagePilot-Datenbank erzeugt), alternativ KIMDBBackupFile.sql (pg_dump) oder
  ExportImageInfo.xml aus ImagePilot-Backups (DataItemLID = Dateinummer).

Aufruf:
  python3 km2dicom.py ZIEL --bilder ORDNER ... --header ORDNER ... --patienten DATEI ...
                           [--format dicom,jpg,png] [--ohne-roh] [--nur NR,NR,...]
  --bilder     Ordner mit <Nr>.0.Img / <Nr>.0.OrgImg (mehrere: erster Fund gewinnt)
  --header     Ordner mit <Nr>.0.ihd / <Nr>.0.Orgihd
  --patienten  KIMDB-Zuordnung.txt, KIMDBBackupFile.sql und/oder ExportImageInfo.xml
               (spätere Dateien überschreiben frühere)
  --format     dicom (Standard), jpg, png oder Kombinationen, z. B. dicom,jpg
  --ohne-roh   nur die bearbeiteten Bilder (.Img), keine Rohbilder (.OrgImg)
Beispiel Praxisserver (Windows):
  py km2dicom.py D:\\Roentgen-Export --bilder \\\\RECHNER\\Roentgenbilder\\Image
     --header \\\\RECHNER\\Roentgenbilder\\Header --patienten \\\\RECHNER\\Roentgenbilder\\DB\\KIMDB-Zuordnung.txt
     --format jpg --ohne-roh
Benötigt: Python 3.9+, numpy, pydicom (für dicom), pillow (für jpg/png).
Vorhandene Zieldateien werden übersprungen, d. h. man kann es immer wieder laufen lassen
(holt dann nur neue Bilder). Ergebnis: ZIEL/<TierID_Name>/<Datum>_<Nr>_<art>.<endung>,
dazu ZIEL/uebersicht.csv (Tier-ID, Name, Datum, Nr, Datei) und ZIEL/protokoll.csv.
"""
import os, re, sys, csv, shutil, argparse, datetime, xml.etree.ElementTree as ET
import numpy as np

CR_STORAGE = '1.2.840.10008.5.1.4.1.1.1'


def lade_pixel(path, w, h):
    b = np.fromfile(path, np.uint8)
    if b[:2].tobytes() != b'KM':
        raise ValueError('keine KM-Kennung')
    b = b[2:]
    if len(b) != w * h * 3 // 2:
        raise ValueError(f'Größe {len(b)} passt nicht zu {w}x{h}')
    msb = b[:w * h].astype(np.uint16)
    l = b[w * h:]
    lsb = np.stack([l >> 4, l & 15], -1).ravel()
    return ((msb << 4) | lsb).reshape(h, w)


def lade_header(path):
    try:
        r = ET.parse(path).getroot()
    except Exception:
        return None
    g = lambda p: (r.findtext(p) or '').strip()
    return {
        'w': int(g('ImgPrm/nWidth') or 0), 'h': int(g('ImgPrm/nHeight') or 0),
        'roh_w': int(g('ItgResult/plateFrameJudgeResult/tx') or 0), 'roh_h': int(g('ItgResult/plateFrameJudgeResult/ty') or 0),
        'dx': g('ImgPrm/pixelSpacing/dX'), 'dy': g('ImgPrm/pixelSpacing/dY'),
        'tags': {e.tag[3:]: (e.text or '').strip() for e in r.iter() if re.fullmatch(r'Tag[0-9A-F]{4}_[0-9A-F]{4}', e.tag)},
    }


def dt_iso(s):
    """'2020-08-11T17:29:59.599' oder '2020-08-11 17:29:59' -> datetime oder None"""
    m = re.match(r'(\d{4})-(\d\d)-(\d\d)[T ](\d\d):(\d\d):(\d\d)', s or '')
    if not m or m.group(1) == '0001':
        return None
    return datetime.datetime(*map(int, m.groups()))


def dt_xml(s):
    """'1/15/2020 12:52:23 PM' -> datetime oder None"""
    try:
        return datetime.datetime.strptime(s, '%m/%d/%Y %I:%M:%S %p')
    except Exception:
        return None


def _copy_tabelle(text, name):
    """Liest eine Tabelle aus einem PostgreSQL-Abzug (COPY ... FROM stdin) als Liste von dicts."""
    m = re.search(r'^COPY (?:\w+\.)?%s \((.*?)\) FROM stdin;\n(.*?)\n\\\.' % name, text, re.S | re.M)
    if not m:
        return []
    spalten = [c.strip().strip('"') for c in m.group(1).split(',')]
    esc = {'\\t': '\t', '\\n': '\n', '\\r': '\r', '\\\\': '\\'}
    zeilen = []
    for z in m.group(2).split('\n'):
        if z:
            werte = [None if v == '\\N' else re.sub(r'\\[tnr\\]', lambda x: esc[x.group()], v) for v in z.split('\t')]
            zeilen.append(dict(zip(spalten, werte)))
    return zeilen


def lade_patienten(dateien):
    """-> {DataItemLID: {'PatientID', 'PatientASCII', 'PatientSex', 'VisitLID', 'zeit'}}"""
    p = {}
    for f in dateien:
        if f.lower().endswith('.sql'):
            t = open(f, encoding='utf-8', errors='replace').read().replace('\r\n', '\n')
            tiere = {r['patient_lid']: r for r in _copy_tabelle(t, 'patient_tbl')}
            for d in _copy_tabelle(t, 'data_item_tbl'):
                a = tiere.get(d['patient_lid']) or {}
                p[int(d['data_item_lid'])] = {
                    'PatientID': a.get('patient_id') or '', 'PatientASCII': a.get('patient_ascii') or '',
                    'PatientSex': a.get('patient_sex') or '', 'VisitLID': d.get('visit_lid') or '',
                    'zeit': dt_iso(d.get('data_item_time'))}
        elif f.lower().endswith('.txt'):  # KIMDB-Zuordnung.txt: Nr|TierID|Name|Geschlecht|Besuch|Zeit
            for z in open(f, encoding='utf-8', errors='replace'):
                s = z.rstrip('\r\n').split('|')
                if len(s) == 6 and s[0].strip().isdigit():
                    p[int(s[0])] = {'PatientID': s[1], 'PatientASCII': s[2], 'PatientSex': s[3],
                                    'VisitLID': s[4], 'zeit': dt_iso(s[5])}
        else:
            for e in ET.parse(f).getroot().findall('Images'):
                d = {c.tag: (c.text or '').strip() for c in e}
                d['zeit'] = dt_xml(d.get('Time', ''))
                p[int(d['DataItemLID'])] = d
    return p


def sauber(s):
    s = re.sub(r'[^A-Za-z0-9ÄÖÜäöüß_.-]+', '_', s or '').strip('_.')
    return s or 'unbekannt'


def fenster(px):
    """Anzeigefenster aus dem Bildinhalt (Header gibt meist den vollen 12-Bit-Bereich vor -> flau)."""
    lo, hi = np.percentile(px[::4, ::4], (0.5, 99.5))
    return float(lo), float(max(hi, lo + 1))


def schreibe_bild(pfad, px, fmt):
    from PIL import Image
    lo, hi = fenster(px)
    b8 = (np.clip((px.astype(np.float32) - lo) / (hi - lo), 0, 1) * 255 + 0.5).astype(np.uint8)
    b8 = 255 - b8  # MONOCHROME1 -> für JPG/PNG umkehren (Knochen hell, Luft dunkel)
    tmp = pfad + '.part'
    if fmt == 'jpg':
        Image.fromarray(b8, 'L').save(tmp, 'JPEG', quality=92)
    else:
        Image.fromarray(b8, 'L').save(tmp, 'PNG', optimize=True)
    os.replace(tmp, pfad)


def schreibe_dicom(pfad, px, nr, art, hdr, pat, aufnahme):
    import pydicom
    from pydicom.dataset import Dataset, FileMetaDataset
    from pydicom.uid import ExplicitVRLittleEndian, generate_uid
    t = hdr['tags'] if hdr else {}
    sop = t.get('0008_0018') or generate_uid(entropy_srcs=['km', str(nr)])
    study = t.get('0020_000D') or generate_uid(entropy_srcs=['km-study', pat.get('VisitLID', ''), str(nr)])
    series = t.get('0020_000E') or generate_uid(entropy_srcs=['km-series', str(nr)])
    if art == 'roh':  # Header des Rohbilds hat dieselbe SOP-UID -> eigene, fest abgeleitete UIDs
        sop = generate_uid(entropy_srcs=[sop, 'OrgImg'])
        series = generate_uid(entropy_srcs=[series, 'OrgImg'])

    meta = FileMetaDataset()
    meta.MediaStorageSOPClassUID = CR_STORAGE
    meta.MediaStorageSOPInstanceUID = sop
    meta.TransferSyntaxUID = ExplicitVRLittleEndian
    meta.ImplementationClassUID = generate_uid(entropy_srcs=['km2dicom'])
    meta.ImplementationVersionName = 'KM2DICOM_1'

    ds = Dataset()
    ds.file_meta = meta
    ds.SpecificCharacterSet = 'ISO_IR 100'
    ds.SOPClassUID = CR_STORAGE
    ds.SOPInstanceUID = sop
    ds.StudyInstanceUID = study
    ds.SeriesInstanceUID = series
    ds.Modality = 'CR'
    ds.ConversionType = 'WSD'
    ds.ImageType = ['DERIVED', 'PRIMARY'] if art == 'bearbeitet' else ['ORIGINAL', 'PRIMARY']
    ds.SeriesDescription = 'ImagePilot bearbeitet' if art == 'bearbeitet' else 'Rohbild (OrgImg)'
    ds.SeriesNumber = 1 if art == 'bearbeitet' else 2
    ds.InstanceNumber = 1
    ds.Manufacturer = t.get('0008_0070') or 'KONICA MINOLTA'
    ds.InstitutionName = t.get('0008_0080', '')
    ds.ManufacturerModelName = 'ImagePilot (konvertiert)'
    ds.PatientName = pat.get('PatientASCII', '') or f'unbekannt {nr}'
    ds.PatientID = pat.get('PatientID', '') or f'UNBEKANNT_{nr}'
    ds.PatientSex = pat.get('PatientSex', '')
    ds.PatientBirthDate = ''
    ds.AccessionNumber = t.get('0008_0050', '')
    ds.StudyID = (t.get('0020_0010') or str(nr))[:16]
    ds.ReferringPhysicianName = ''
    st = dt_iso(t.get('0008_0020')) or aufnahme
    ct = dt_iso(t.get('0008_0023')) or aufnahme
    if st:
        ds.StudyDate, ds.StudyTime = st.strftime('%Y%m%d'), st.strftime('%H%M%S')
    if ct:
        ds.ContentDate, ds.ContentTime = ct.strftime('%Y%m%d'), ct.strftime('%H%M%S')
        ds.AcquisitionDate, ds.AcquisitionTime = ds.ContentDate, ds.ContentTime
    ds.ImageComments = f'ImagePilot DataItemLID {nr} ({"Img" if art == "bearbeitet" else "OrgImg"})'

    ds.Rows, ds.Columns = px.shape
    ds.SamplesPerPixel = 1
    ds.PhotometricInterpretation = 'MONOCHROME1'  # ImagePilot: hoher Wert = dunkel (bis 16.11.2026 fälschlich MONOCHROME2)
    ds.BitsAllocated, ds.BitsStored, ds.HighBit, ds.PixelRepresentation = 16, 12, 11, 0
    if hdr and hdr['dx'] and hdr['dy']:
        ds.ImagerPixelSpacing = [hdr['dy'], hdr['dx']]
        ds.PixelSpacing = [hdr['dy'], hdr['dx']]
    lo, hi = fenster(px)
    ds.WindowCenter, ds.WindowWidth = f'{(lo + hi) / 2:.0f}', f'{hi - lo:.0f}'
    ds.WindowCenterWidthExplanation = 'automatisch (0,5-99,5 %)'
    ds.PixelData = px.astype('<u2').tobytes()

    tmp = pfad + '.part'
    ds.save_as(tmp, enforce_file_format=True)
    os.replace(tmp, pfad)


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('ziel')
    ap.add_argument('--bilder', nargs='+', required=True)
    ap.add_argument('--header', nargs='+', required=True)
    ap.add_argument('--patienten', nargs='+', required=True)
    ap.add_argument('--format', default='dicom')
    ap.add_argument('--ohne-roh', action='store_true')
    ap.add_argument('--nur')
    a = ap.parse_args()
    formate = [f.strip().lower() for f in a.format.split(',') if f.strip()]
    if not formate or set(formate) - {'dicom', 'jpg', 'png'}:
        ap.error('--format: dicom, jpg und/oder png')
    bilder = a.bilder
    header = a.header
    pat = lade_patienten(a.patienten)
    print(f'{len(pat)} Bilder mit Tierzuordnung geladen', flush=True)

    dateien = {}  # (nr, endung) -> pfad ; erste Quelle gewinnt
    for q in bilder:
        for f in os.listdir(q):
            m = re.fullmatch(r'(\d+)\.0\.(Img|OrgImg)', f)
            if m:
                dateien.setdefault((int(m.group(1)), m.group(2)), os.path.join(q, f))
    nummern = sorted({n for n, _ in dateien})
    if a.nur:
        nur = {int(x) for x in a.nur.split(',')}
        nummern = [n for n in nummern if n in nur]

    def finde_header(name):
        for h in header:
            p = os.path.join(h, name)
            if os.path.exists(p):
                return lade_header(p)
        return None

    endungen = {'dicom': 'dcm', 'jpg': 'jpg', 'png': 'png'}
    arten = [('Img', 'bearbeitet', 'ihd')] + ([] if a.ohne_roh else [('OrgImg', 'roh', 'Orgihd')])
    os.makedirs(a.ziel, exist_ok=True)
    neu_ueb = not os.path.exists(os.path.join(a.ziel, 'uebersicht.csv'))
    def oeffne(name):  # BOM nur bei neuer Datei (damit Excel Umlaute richtig zeigt)
        pfad = os.path.join(a.ziel, name)
        return open(pfad, 'a', newline='', encoding='utf-8' if os.path.exists(pfad) else 'utf-8-sig')
    protokoll, uebersicht = oeffne('protokoll.csv'), oeffne('uebersicht.csv')
    log, ueb = csv.writer(protokoll, delimiter=';'), csv.writer(uebersicht, delimiter=';')
    if neu_ueb:
        ueb.writerow(['TierID', 'Name', 'Datum', 'Nr', 'Art', 'Datei'])
    vorhanden = {}  # (ordner, nr, art) -> {endungen}; einmal lokal einlesen statt pro Bild zu prüfen
    for wurzel, _, namen in os.walk(a.ziel):
        for n in namen:
            m = re.fullmatch(r'[^_]+_(\d+)_(bearbeitet|roh)\.(dcm|jpg|png)', n)
            if m:
                vorhanden.setdefault((os.path.basename(wurzel), int(m[1]), m[2]), set()).add(m[3])
    ok = fehler = 0
    for i, nr in enumerate(nummern, 1):
        p = pat.get(nr, {})
        aufnahme = p.get('zeit')
        if p:
            pid, name = p.get('PatientID', ''), p.get('PatientASCII', '')
            ordner = os.path.join(a.ziel, sauber(pid if name.upper() in pid.upper() else f'{pid}_{name}'))
        else:
            ordner = os.path.join(a.ziel, 'ohne_Zuordnung')
        for endung, art, hname in arten:
            src = dateien.get((nr, endung))
            if not src:
                continue
            # schon umgewandelt? Dann Header gar nicht erst lesen (spart bei Quelle auf einer
            # Netzfreigabe pro Lauf Tausende Dateizugriffe; Datum steckt im Dateinamen).
            schon = vorhanden.get((os.path.basename(ordner), nr, art), set())
            if 'png' in schon or all(endungen[f] in schon for f in formate):
                continue
            hdr = finde_header(f'{nr}.0.{hname}')
            st = dt_iso(hdr['tags'].get('0008_0020')) if hdr else None
            datum = (st or aufnahme).strftime('%Y-%m-%d') if (st or aufnahme) else 'ohne-Datum'
            os.makedirs(ordner, exist_ok=True)
            notiz = lambda dst: ueb.writerow([p.get('PatientID', ''), p.get('PatientASCII', ''), datum, nr, art, os.path.relpath(dst, a.ziel)])
            with open(src, 'rb') as fh:
                kopf = fh.read(8)
            if kopf.startswith(b'\x89PNG'):  # in ImagePilot importiertes Bild: einfach als PNG übernehmen
                dst = os.path.join(ordner, f'{datum}_{nr}_{art}.png')
                if not os.path.exists(dst):
                    shutil.copyfile(src, dst)
                    log.writerow([nr, art, src, dst, 'PNG kopiert', p.get('PatientASCII', '')]); notiz(dst); ok += 1
                continue
            ziele = [(f, os.path.join(ordner, f'{datum}_{nr}_{art}.{endungen[f]}')) for f in formate]
            ziele = [(f, d) for f, d in ziele if not os.path.exists(d)]
            if not ziele:
                continue
            try:
                if not hdr or not hdr['w']:
                    raise ValueError('Header fehlt oder defekt')
                w, h = hdr['w'], hdr['h']
                if art == 'roh':  # ImgPrm im .Orgihd nennt die Maße des bearbeiteten Bildes
                    w, h = hdr['roh_w'], hdr['roh_h']
                px = lade_pixel(src, w, h)
                for f, dst in ziele:
                    if f == 'dicom':
                        schreibe_dicom(dst, px, nr, art, hdr, p, aufnahme)
                    else:
                        schreibe_bild(dst, px, f)
                    log.writerow([nr, art, src, dst, 'ok', p.get('PatientASCII', '')]); notiz(dst); ok += 1
            except Exception as e:
                log.writerow([nr, art, src, '', f'FEHLER {e}', p.get('PatientASCII', '')]); fehler += 1
        protokoll.flush(); uebersicht.flush()
        if i % 50 == 0 or i == len(nummern):
            print(f'{i}/{len(nummern)} Nummern, {ok} Dateien neu, {fehler} Fehler', flush=True)
    protokoll.close(); uebersicht.close()
    return 1 if fehler else 0


if __name__ == '__main__':
    sys.exit(main())
