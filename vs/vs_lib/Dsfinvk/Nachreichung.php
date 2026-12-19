<?php
namespace Vetsoft\Dsfinvk;

/**
 * Reicht die DSFinV-K-Kassenabschluesse ab einem Datum (neu) bei Fiskaly
 * ein - fuer Tage, die nie eingereicht wurden, und fuer Abschluesse mit
 * falschem Zeitfenster (der erste je eingereichte Abschluss hatte die
 * Untergrenze 0 und enthielt damit alle Belege seit Beginn).
 *
 * Ablauf von ausfuehren() ("Neuaufbau ab Datum"):
 *   0. Sicherung: Ist unter den zu ersetzenden ein Abschluss der frueheren
 *      Klassik-Oberflaeche (metadata {"a":"b"}, mit Einzelaufzeichnungen),
 *      bricht der Lauf ab, bevor etwas geloescht wird;
 *   1. alle schon eingereichten Abschluesse ab dem Datum bei Fiskaly
 *      loeschen, neuester zuerst (Fiskaly behaelt die Werte, setzt nur
 *      DELETED) und dsfinvk_closing_id leeren - auch die von spaeter
 *      stornierten Kassenabschluessen: Deren Belege stecken im naechsten
 *      Abschluss, die alte Meldung wuerde sie doppelt zaehlen (die fruehere
 *      Oberflaeche hat die Meldung beim Storno nicht zurueckgezogen);
 *   2. alle Kassenabschluesse ab dem Datum der Reihe nach einreichen,
 *      aeltester zuerst, jeweils mit dem Fenster ab dem vorherigen
 *      Kassenabschluss und dem Original-Geschaeftsdatum.
 * Der Zeitraum reicht immer bis zum neuesten Abschluss, damit nie aeltere
 * hinter juengere eingereicht werden. Bricht ein Lauf ab, kann er einfach
 * wiederholt werden (bereits neu eingereichte werden wieder geloescht und
 * neu eingereicht).
 *
 * Tage ohne signierte Belege dieses Kassen-Clients (z. B. nur nie
 * signierte Klassik-Kassenbewegungen, oder nur Belege der frueheren TSS bis
 * 09/2021) werden uebersprungen; Belege eines anderen Clients kommen nie in
 * einen Abschluss (ClosingBuilder::nachClient()). Alt-Forderungsentstehungen
 * (altes Modell, negative Zahlung) gehoeren zu keiner Buchung und bleiben
 * deshalb bewusst draussen.
 */
final class Nachreichung
{
    /** @var callable */
    private $fortschritt;

    public function __construct(
        private readonly object $db,
        private readonly ClosingBuilder $builder,
        private readonly DsfinvkClient $client,
        ?callable $fortschritt = null,
    ) {
        $this->fortschritt = $fortschritt ?? static function (string $text): void {
        };
    }

    /**
     * Abgeschlossene, nicht stornierte Kassenabschluesse ab $abDatum
     * ('Y-m-d'), aeltester zuerst: [kasse_id, datum 'Y-m-d', time_id, closing_id|null].
     */
    public function abschluesse(string $abDatum): array
    {
        $this->db->query_params(
            "SELECT kasse_id, to_char(datum, 'YYYY-MM-DD'), time_id, dsfinvk_closing_id FROM vs_kasse " .
            "WHERE kasseb_id_anfangsbestand IS NOT NULL AND storno <> '1' AND datum >= $1 ORDER BY time_id",
            [$abDatum]
        );
        $liste = [];
        while ($row = $this->db->fetch_row()) {
            $liste[] = [(int)$row[0], (string)$row[1], (int)$row[2], $row[3] ?: null];
        }
        $this->db->free_result();
        return $liste;
    }

    /**
     * Eingereichte Meldungen von Kassenabschluessen ab $abDatum, die nicht
     * (mehr) eingereicht werden - storniert oder unvollstaendig. Sie werden
     * beim Neuaufbau nur geloescht: [kasse_id, datum, time_id, closing_id].
     */
    public function zurueckzuziehen(string $abDatum): array
    {
        $this->db->query_params(
            "SELECT kasse_id, to_char(datum, 'YYYY-MM-DD'), time_id, dsfinvk_closing_id FROM vs_kasse " .
            "WHERE dsfinvk_closing_id IS NOT NULL AND (storno = '1' OR kasseb_id_anfangsbestand IS NULL) AND datum >= $1 ORDER BY time_id",
            [$abDatum]
        );
        $liste = [];
        while ($row = $this->db->fetch_row()) {
            $liste[] = [(int)$row[0], (string)$row[1], (int)$row[2], (string)$row[3]];
        }
        $this->db->free_result();
        return $liste;
    }

    /**
     * Was ein Neuaufbau ab $abDatum einreichen wuerde - aendert nichts und
     * braucht keine Verbindung zu Fiskaly.
     * Rueckgabe ['abschluesse' => [...], 'summe' => [...]].
     */
    public function vorschau(string $abDatum): array
    {
        $zeilen = [];
        $summe = ['abschluesse' => 0, 'schon_eingereicht' => 0, 'ohne_belege' => 0, 'belege' => 0, 'fremde_belege' => 0, 'umsatz' => 0.0, 'bar' => 0.0];
        foreach ($this->abschluesse($abDatum) as [$kasseId, $datum, $timeId, $closingId]) {
            [$von, $bis] = $this->builder->fensterFuer($timeId, $datum);
            $ids = $this->builder->transaktionen($von, $bis);
            [$payload, $fehler] = $ids
                ? $this->builder->bauen($kasseId, $von, $bis, $datum, $this->client->clientId())
                : [null, 'Keine TSE-Transaktionen in diesem Zeitraum gefunden.'];
            $zahlung = $payload['cash_statement']['payment'] ?? null;
            $fremde = $this->fremdeBelege($ids);
            $zeilen[] = [
                'kasse_id' => $kasseId,
                'datum' => $datum,
                'schon_eingereicht' => $closingId !== null,
                'von' => $von,
                'bis' => $bis,
                'belege' => count($ids) - $fremde,
                'fremde_belege' => $fremde,
                'gesamt' => $zahlung['full_amount'] ?? 0.0,
                'bar' => $zahlung['cash_amount'] ?? 0.0,
                'hinweis' => $fehler,
            ];
            $summe['abschluesse']++;
            $summe['schon_eingereicht'] += $closingId !== null ? 1 : 0;
            $summe['ohne_belege'] += $fehler !== null ? 1 : 0;
            $summe['belege'] += count($ids) - $fremde;
            $summe['fremde_belege'] += $fremde;
            $summe['umsatz'] = round($summe['umsatz'] + ($zahlung['full_amount'] ?? 0.0), 2);
            $summe['bar'] = round($summe['bar'] + ($zahlung['cash_amount'] ?? 0.0), 2);
        }
        $summe['zurueckzuziehen'] = count($this->zurueckzuziehen($abDatum));
        return ['abschluesse' => $zeilen, 'summe' => $summe];
    }

    /** Wie viele der Belege gehoeren zu einem anderen Kassen-Client (fruehere TSS)? */
    private function fremdeBelege(array $ids): int
    {
        if (!$ids) return 0;
        $platz = implode(',', array_map(fn($i) => '$' . ($i + 2), array_keys($ids)));
        $this->db->query_params(
            "SELECT count(*) FROM vs_transaction WHERE transaction_id IN ($platz) AND gv_typ <> 'Init' " .
            "AND COALESCE(json->>'client_id', '') NOT IN ('', $1)",
            array_merge([$this->client->clientId()], array_values($ids))
        );
        $n = (int)($this->db->fetch_row()[0] ?? 0);
        $this->db->free_result();
        return $n;
    }

    /**
     * Neuaufbau ab $abDatum (siehe Klassenkommentar). Rueckgabe
     * ['geloescht', 'eingereicht', 'ohne_belege', 'fehler' => ?string];
     * bei einem Fehler stoppt der Lauf (wiederholbar).
     */
    public function ausfuehren(string $token, string $abDatum): array
    {
        $bericht = ['geloescht' => 0, 'eingereicht' => 0, 'ohne_belege' => 0, 'fehler' => null];
        $abschluesse = $this->abschluesse($abDatum);
        // Ein bereits gemeldeter Tag darf beim Neuaufbau nicht ersatzlos
        // verschwinden, z.B. wenn nur Belege eines früheren Clients vorliegen.
        foreach ($abschluesse as [$kasseId, $datum, $zeit, $closingId]) {
            if ($closingId === null) continue;
            [$von, $bis] = $this->builder->fensterFuer($zeit, $datum);
            [$ersatz, $fehler] = $this->builder->bauen($kasseId, $von, $bis, $datum, $this->client->clientId());
            if ($ersatz === null) {
                $bericht['fehler'] = "Kein Ersatz für Kassenabschluss $kasseId ($datum): $fehler Nichts geändert.";
                return $bericht;
            }
        }
        // Loeschen: alle eingereichten ab dem Datum, inkl. stornierter/unvollstaendiger, neuester zuerst
        $loeschen = array_merge(array_filter($abschluesse, fn($a) => $a[3] !== null), $this->zurueckzuziehen($abDatum));
        usort($loeschen, fn($a, $b) => $b[2] <=> $a[2]);

        // Nie Abschluesse der frueheren Oberflaeche ersetzen: Sie enthalten die
        // Einzelaufzeichnungen, ClosingBuilder nur Summen (Befund 20.11.2026).
        // Erst alle pruefen, dann loeschen - bei einem Treffer bleibt alles unveraendert.
        foreach ($loeschen as [$kasseId, $datum, , $closingId]) {
            [$alt, $fehler] = $this->client->istAltAbschluss($token, $closingId);
            if ($fehler !== null || $alt) {
                $bericht['fehler'] = $fehler !== null
                    ? "Prüfen Kassenabschluss $kasseId ($datum): $fehler"
                    : "Kassenabschluss $kasseId ($datum) stammt von der früheren Oberfläche (mit Einzelaufzeichnungen) und wird nicht ersetzt. "
                      . "Nachreichung nur für einen späteren Zeitraum starten (--ab nach $datum). Nichts geändert.";
                return $bericht;
            }
        }

        foreach ($loeschen as [$kasseId, $datum, , $closingId]) {
            $fehler = $this->client->cashPointClosingLoeschen($token, $closingId);
            if ($fehler !== null) {
                $bericht['fehler'] = "Löschen Kassenabschluss $kasseId ($datum): $fehler";
                return $bericht;
            }
            $this->db->query_params("UPDATE vs_kasse SET dsfinvk_closing_id = NULL WHERE kasse_id = $1", [$kasseId]);
            $this->db->free_result();
            $bericht['geloescht']++;
            ($this->fortschritt)("gelöscht: $datum (Kasse $kasseId)");
        }

        foreach ($abschluesse as [$kasseId, $datum, $timeId]) {
            [$von, $bis] = $this->builder->fensterFuer($timeId, $datum);
            [$payload, $fehler] = $this->builder->bauen($kasseId, $von, $bis, $datum, $this->client->clientId());
            if ($payload === null) {
                // keine (eigenen) signierten Belege an diesem Tag
                $bericht['ohne_belege']++;
                ($this->fortschritt)("übersprungen: $datum (Kasse $kasseId): $fehler");
                continue;
            }
            [$neueId, $fehler] = $this->client->cashPointClosingEinreichen($token, $payload);
            if ($fehler !== null) {
                $bericht['fehler'] = "Einreichen Kassenabschluss $kasseId ($datum): $fehler";
                return $bericht;
            }
            $this->db->query_params("UPDATE vs_kasse SET dsfinvk_closing_id = $1 WHERE kasse_id = $2", [$neueId, $kasseId]);
            $this->db->free_result();
            $bericht['eingereicht']++;
            ($this->fortschritt)("eingereicht: $datum (Kasse $kasseId)");
        }
        return $bericht;
    }
}
