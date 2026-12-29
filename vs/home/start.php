<?php
/*
 *      start.php
 *      Start-Dashboard - alleinige Landingpage nach dem Login
 *      (home/start.php (Klassik) 2026-08-10 geloescht, der Standard/26-
 *      Menue-Umschalter 2026-08-14 entfernt).
 *
 *      Kein eigenes Backend: laedt parallel (Promise.allSettled, ein
 *      fehlschlagender Call darf die anderen nicht leerraeumen) aus vier
 *      bereits bestehenden REST-Endpunkten (Termine, Wartezimmer, Aufgaben,
 *      Bestellungen) sowie unveraendert aus dem klassischen
 *      home/handlechat.php (Chat/Team-Online - eigene fetch()-Aufrufe statt
 *      apiFetch(), weil handlechat.php per klassischem office_login()
 *      auf Sitzungsablauf mit Redirect statt JSON-401 reagiert).
 *
 *      3-Stufen-Hierarchie (siehe Design-Mockup dieser Session):
 *      Stufe 1 = Termine heute + Wartezimmer (zeitkritisch, Akzentfarben),
 *      Stufe 2 = Aufgaben + Bestellungen (ruhig, wie in der Klassik),
 *      Stufe 3 = Chat + Team-Online (einklappbarer Streifen, Default zu -
 *      die Klassik-Kritik "Chat nimmt zu viel Platz weg" war der Ausloeser).
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();
office_login($db, $can_insert, $can_edit, $can_delete);
global $user_kurz, $user_chat_color, $user_vorname;
$db->close();

$stunde = (int)date("G");
if ($stunde < 11) { $gruss = "Guten Morgen"; }
elseif ($stunde < 18) { $gruss = "Hallo"; }
else { $gruss = "Guten Abend"; }
if (($user_vorname ?? "") !== "") { $gruss .= " " . $user_vorname; }

$heute = date('Y-m-d');

// Duplikat aus start.php::chat_kuerzel_tooltip() - siehe dortiger
// Kommentar, wieso das nicht zentralisiert ist (handlechat.php ist reine
// Request-Verarbeitung ohne UI-Kontext).
$chat_tooltip = "Kürzel:\n" .
    "/kunde  – Ich muss hier unbedingt gerettet werden\n" .
    "/labor  – Ich brauche jemand für Laboruntersuchungen\n" .
    "/blut  – Ich brauche jemand für eine Blutabnahme\n" .
    "/röntgen  – Ich brauche jemand zum Röntgen / zur Röntgenentwicklung\n" .
    "/hund  – Hilfe! Jemand muss mir den Hund festhalten!\n" .
    "/katze  – Hilfe! Jemand muss mir die Katze festhalten!\n\n" .
    "Smileys: :-)  :-(  ;-)  :-|  :D  :P  :*  :C  :!  :B  *lol*  *kiss*";

$chat_text_refresh = chat_text_refresh;
$chat_user_refresh = chat_user_refresh;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Start - VS-Office</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../vs_office_inc/entry.css">
    <style>
        body { background: linear-gradient(180deg, var(--vs-canvas-1), var(--vs-canvas-2) 420px, var(--vs-canvas-2)); min-height: 100vh; }

        .vs_start26_toolbar { display: grid; grid-template-columns: repeat(6, 1fr); gap: 0.85rem; margin-bottom: 1.75rem; }
        @media (max-width: 900px) { .vs_start26_toolbar { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 560px) { .vs_start26_toolbar { grid-template-columns: repeat(2, 1fr); } }
        .vs_start26_tile {
            background: var(--vs-panel); border: 1px solid var(--bs-border-color); border-radius: 0.75rem;
            padding: 1rem 0.75rem; text-align: center; text-decoration: none; color: var(--vs-ink);
            box-shadow: 0 10px 24px -18px rgba(15, 40, 30, 0.45);
            display: flex; flex-direction: column; align-items: center; gap: 0.5rem;
            transition: transform 0.15s ease;
        }
        .vs_start26_tile:hover { transform: translateY(-2px); color: var(--vs-ink); }
        .vs_start26_tile i { font-size: 1.4rem; color: var(--vs-accent); }
        .vs_start26_tile span { font-size: 0.875rem; font-weight: 550; line-height: 1.35; color: var(--vs-ink); }
        .vs_start26_tile.is-new { position: relative; border-color: var(--vs-accent-2); }
        .vs_start26_verfall { border-left: 4px solid var(--bs-danger); }
        .vs_start26_verfall .vs_dash_panel_icon { color: var(--bs-danger); }
        .vs_start26_verfall .vs_dash_panel_row .date.vs_start26_verfall_bald { color: #b45309; font-weight: 600; }
        .vs_start26_rueckruf { border-left: 4px solid var(--vs-accent); }
        .vs_start26_rueckruf .vs_dash_panel_icon { color: var(--vs-accent); }
        .vs_start26_rueckruf .vs_dash_panel_row > span:first-child { min-width: 0; overflow-wrap: anywhere; }
        .vs_start26_rueckruf .vs_dash_panel_row .date { font-weight: 600; }
        .vs_start26_tile.is-new::after {
            content: "neu"; position: absolute; top: -0.5rem; right: -0.4rem;
            background: var(--vs-accent-2); color: #fff; font-size: 0.62rem; font-weight: 700;
            letter-spacing: 0.04em; padding: 0.15rem 0.4rem; border-radius: 999px; text-transform: uppercase;
        }

        .vs_start26_tierlabel { font-size: 0.72rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--bs-secondary-color); opacity: 0.75; margin: 0 0 0.6rem 0.1rem; }

        .vs_dash_herocard { border-radius: 0.9rem; padding: 1.25rem 1.35rem 1.4rem; border: 1px solid transparent; height: 100%; }
        .vs_dash_herocard-termin { background: var(--vs-accent-2-soft); border-color: var(--vs-accent-2); }
        .vs_dash_herocard-wartezimmer { background: var(--vs-accent-soft); border-color: var(--vs-accent); }
        .vs_dash_herocard .herocard-title { display: flex; align-items: center; gap: 0.5rem; font-size: 0.78rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; margin-bottom: 0.9rem; }
        .vs_dash_herocard-termin .herocard-title { color: var(--vs-accent-2-dark); }
        .vs_dash_herocard-wartezimmer .herocard-title { color: var(--vs-accent-dark); }
        .vs_dash_hero_number { font-family: "Newsreader Variable", Georgia, serif; font-size: 2.3rem; font-weight: 600; line-height: 1; margin-bottom: 0.2rem; font-variant-numeric: tabular-nums; }
        .vs_dash_herocard-termin .vs_dash_hero_number { color: var(--vs-accent-2-dark); }
        .vs_dash_herocard-wartezimmer .vs_dash_hero_number { color: var(--vs-accent-dark); }
        .vs_dash_herocard .hero-sub { font-size: 0.88rem; margin-bottom: 0.15rem; }
        .vs_dash_herocard .hero-sub-meta { font-size: 0.8rem; opacity: 0.82; margin-bottom: 0.9rem; }
        .vs_dash_herocard-termin .hero-sub, .vs_dash_herocard-termin .hero-sub-meta { color: var(--vs-accent-2-dark); }
        .vs_dash_herocard-wartezimmer .hero-sub, .vs_dash_herocard-wartezimmer .hero-sub-meta { color: var(--vs-accent-dark); }
        .vs_dash_herocard .herocard-divider { height: 1px; background: rgba(0,0,0,0.08); margin: 0.85rem 0 0.7rem; }

        .vs_dash_termin_row { display: flex; align-items: baseline; gap: 0.6rem; padding: 0.38rem 0.5rem 0.38rem 0.6rem; border-left: 3px solid transparent; border-radius: 0.3rem; font-size: 0.85rem; text-decoration: none; color: var(--vs-ink); cursor: pointer; }
        .vs_dash_termin_row:hover { background: rgba(255,255,255,0.45); }
        .vs_dash_termin_row .t-time { font-variant-numeric: tabular-nums; font-weight: 600; width: 2.9rem; flex-shrink: 0; }
        .vs_dash_termin_row .t-who { flex: 1; }
        .vs_dash_termin_row .t-what { color: var(--bs-secondary-color); font-size: 0.78rem; }
        .vs_dash_termin_row .t-ta { font-size: 0.66rem; font-weight: 700; background: rgba(0,0,0,0.06); color: var(--bs-secondary-color); border-radius: 999px; padding: 0.08rem 0.4rem; flex-shrink: 0; }
        .vs_dash_termin_row.is-muted { opacity: 0.5; }
        .vs_dash_termin_row.is-muted .t-who { text-decoration: line-through; }

        .vs_dash_wz_row { display: flex; align-items: baseline; gap: 0.6rem; padding: 0.38rem 0.2rem; font-size: 0.85rem; text-decoration: none; color: var(--vs-accent-dark); cursor: pointer; }
        .vs_dash_wz_row:hover { background: rgba(255,255,255,0.45); }
        .vs_dash_wz_row + .vs_dash_wz_row { border-top: 1px dashed rgba(11,83,70,0.18); }
        .vs_dash_wz_row .t-who { flex: 1; }
        .vs_dash_wz_row .t-wait { font-size: 0.78rem; font-variant-numeric: tabular-nums; flex-shrink: 0; }
        .vs_dash_wz_row .t-time { font-variant-numeric: tabular-nums; font-weight: 600; width: 2.9rem; flex-shrink: 0; }

        .vs_dash_herocard_foot { margin-top: 0.85rem; font-size: 0.8rem; display: flex; justify-content: space-between; align-items: center; }
        .vs_dash_herocard_foot a { text-decoration: none; font-weight: 600; }
        .vs_dash_herocard-termin .vs_dash_herocard_foot { color: var(--vs-accent-2-dark); }
        .vs_dash_herocard-wartezimmer .vs_dash_herocard_foot { color: var(--vs-accent-dark); }

        .vs_dash_panel_row { display: flex; justify-content: space-between; gap: 0.75rem; padding: 0.45rem 0; font-size: 0.87rem; text-decoration: none; color: var(--vs-ink); }
        .vs_dash_panel_row:hover { color: var(--vs-accent-2-dark); }
        .vs_dash_panel_row + .vs_dash_panel_row { border-top: 1px solid var(--bs-border-color); }
        .vs_dash_panel_row .date { color: var(--bs-secondary-color); font-variant-numeric: tabular-nums; white-space: nowrap; }

        .vs_start26_chatstrip { background: var(--vs-panel); border: 1px solid var(--bs-border-color); border-radius: 0.75rem; overflow: hidden; margin-top: 0.5rem; }
        .vs_start26_chatstrip_toggle { all: unset; box-sizing: border-box; display: flex; align-items: center; gap: 0.6rem; width: 100%; padding: 0.7rem 1.1rem; cursor: pointer; font-size: 0.85rem; font-weight: 600; color: var(--bs-secondary-color); }
        .vs_start26_chatstrip_toggle:hover { background: var(--vs-canvas-1); }
        .vs_start26_chatstrip_toggle .chev { margin-left: auto; transition: transform 0.18s ease; }
        .vs_start26_chatstrip.is-open .chev { transform: rotate(180deg); }
        .vs_start26_badge { background: var(--vs-accent); color: #fff; font-size: 0.68rem; font-weight: 700; border-radius: 999px; padding: 0.08rem 0.48rem; font-variant-numeric: tabular-nums; }
        .vs_start26_chatstrip_body { border-top: 1px solid var(--bs-border-color); display: grid; grid-template-columns: 2.2fr 1fr; }
        @media (max-width: 700px) { .vs_start26_chatstrip_body { grid-template-columns: 1fr; } }
        .vs_start26_chatlog { padding: 0.9rem 1.1rem; max-height: 220px; overflow-y: auto; font-size: 0.85rem; line-height: 1.7; }
        .vs_start26_chat_input_row { display: flex; gap: 0.5rem; padding: 0 1.1rem 1rem; }
        .vs_start26_chat_input_row input { flex: 1; border: 1px solid var(--bs-border-color); border-radius: 0.5rem; padding: 0.45rem 0.7rem; font-size: 0.85rem; }
        .vs_start26_chat_input_row button { border: none; background: var(--vs-accent); color: #fff; border-radius: 0.5rem; padding: 0.45rem 0.9rem; font-size: 0.85rem; font-weight: 600; }
        .vs_start26_online { border-left: 1px solid var(--bs-border-color); padding: 0.9rem 1.1rem; font-size: 0.83rem; }
        @media (max-width: 700px) { .vs_start26_online { border-left: none; border-top: 1px solid var(--bs-border-color); } }
        .vs_start26_online h4 { margin: 0 0 0.5rem; font-size: 0.72rem; letter-spacing: 0.05em; text-transform: uppercase; color: var(--bs-secondary-color); }
    </style>
</head>
<body>
    <?php
    echo '<div class="container border-1 bg-secondary bg-opacity-50">';
    include "../vs_office_inc/bs_navbar.php";
    echo '</div>';
    ?>
    <div id="app">
        <div class="container-fluid" style="max-width: 1180px;">
            <div class="vs_dash_hero">
                <h1 class="vs_dash_greeting vs_entry_display"><?php echo htmlspecialchars($gruss); ?></h1>
                <p class="vs_dash_subline">Hier ist der aktuelle Stand der Praxis.</p>
            </div>

            <div class="vs_start26_toolbar">
                <a v-for="t in tiles" :key="t.href" class="vs_start26_tile" :class="{ 'is-new': t.isNew }" :href="t.href" target="_blank">
                    <i :class="t.icon"></i>
                    <span>{{ t.label }}</span>
                </a>
            </div>

            <div class="vs_start26_tierlabel">Jetzt wichtig</div>
            <div class="row g-3">
                <div class="col-lg-6" id="termine-heute">
                    <div class="vs_dash_herocard vs_dash_herocard-termin">
                        <div class="herocard-title"><i class="bi bi-calendar3"></i> Nächster Termin</div>
                        <template v-if="naechsterTermin">
                            <div class="vs_dash_hero_number">{{ formatCountdown(minutenBisNaechsterTermin) }}</div>
                            <div class="hero-sub"><strong>{{ naechsterTermin.besitzer_name }}</strong><template v-if="naechsterTermin.patient_name"> · {{ naechsterTermin.patient_name }}</template></div>
                            <div class="hero-sub-meta">{{ naechsterTermin.start_zeit }} · {{ naechsterTermin.terminart_bezeichnung || 'ohne Terminart' }}<template v-if="naechsterTermin.ta"> · TA {{ naechsterTermin.ta }}</template></div>
                        </template>
                        <div v-else class="vs_dash_empty">
                            <i class="bi bi-check-circle vs_dash_empty_icon"></i> Keine weiteren Termine heute
                        </div>

                        <template v-if="restlicheTermine.length > 0">
                            <div class="herocard-divider"></div>
                            <a v-for="t in restlicheTermine" :key="t.id" class="vs_dash_termin_row" :class="{ 'is-muted': isTerminMuted(t) }"
                               :style="{ borderLeftColor: t.terminart_farbe || '#adb5bd' }"
                               :href="'../kartei/karteikarte.php?besitzer_id=' + t.besitzer_id + (t.patient_id ? '&patient_id=' + t.patient_id : '')" target="_blank">
                                <span class="t-time">{{ t.start_zeit }}</span>
                                <span class="t-who">{{ t.besitzer_name }}<span class="t-what"> · {{ t.terminart_bezeichnung || 'ohne Terminart' }}<template v-if="t.status === 'abgesagt'"> · abgesagt</template></span></span>
                                <span class="t-ta">{{ t.ta || '–' }}</span>
                            </a>
                        </template>

                        <div class="vs_dash_herocard_foot">
                            <span>{{ termineHeute.length }} Termin<template v-if="termineHeute.length !== 1">e</template> heute</span>
                            <a href="../tools/termin.php" target="_blank">Alle anzeigen →</a>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="vs_dash_herocard vs_dash_herocard-wartezimmer">
                        <div class="herocard-title"><i class="bi bi-people"></i> Wartezimmer</div>
                        <div class="vs_dash_hero_number">{{ wartezimmer.length }}</div>
                        <div class="hero-sub">{{ wartezimmer.length === 1 ? 'Patient wartet' : 'Patienten warten' }}</div>
                        <div class="hero-sub-meta">&nbsp;</div>

                        <template v-if="wartezimmer.length > 0">
                            <div class="herocard-divider"></div>
                            <a v-for="w in wartezimmer" :key="w.id" class="vs_dash_wz_row"
                               :href="'../kartei/karteikarte.php?besitzer_id=' + w.besitzer_id" target="_blank">
                                <span class="t-time">{{ w.ankunft }}</span>
                                <span class="t-who">{{ w.besitzer_name }}</span>
                                <span class="t-wait" :class="wartezeitKlasse(w)" title="Zeit seit Ankunft">{{ wartezeitText(w) }}</span>
                                <span class="t-ta">{{ w.ta || '–' }}</span>
                            </a>
                        </template>
                        <div v-else class="vs_dash_empty">
                            <i class="bi bi-check-circle vs_dash_empty_icon"></i> Aktuell niemand im Wartezimmer
                        </div>

                        <div class="vs_dash_herocard_foot">
                            <span>&nbsp;</span>
                            <a href="../tools/wartezimmer.php" target="_blank">Wartezimmer öffnen →</a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="vs_start26_tierlabel" style="margin-top: 1.6rem;">Zu erledigen</div>
            <div class="row g-3">
                <div class="col-12">
                    <div class="vs_dash_panel vs_start26_rueckruf">
                        <div class="vs_dash_panel_title"><i class="bi bi-alarm vs_dash_panel_icon"></i> Heute dran · Rückrufe</div>
                        <template v-if="rueckrufeOffen.length > 0">
                            <a v-for="r in rueckrufeOffen.slice(0, 6)" :key="r.id" class="vs_dash_panel_row" :href="'../tools/rueckruf.php?rueckruf_id=' + r.id" target="_blank">
                                <span><strong>{{ r.patient_name }}</strong> <template v-if="r.besitzer_name"> · {{ r.besitzer_name }}, {{ r.besitzer_vorname }}</template> · {{ r.grund }}</span>
                                <span class="date" :class="{ 'text-danger': r.faellig_am < today, 'text-primary': r.faellig_am === today }">{{ rueckrufDatumText(r.faellig_am) }}</span>
                            </a>
                            <a class="vs_dash_panel_row fw-semibold" href="../tools/rueckruf.php" target="_blank"><span>Alle offenen Rückrufe anzeigen</span><span>→</span></a>
                        </template>
                        <div v-else class="vs_dash_empty"><i class="bi bi-check-circle vs_dash_empty_icon"></i> Keine offenen Rückrufe</div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="vs_dash_panel">
                        <div class="vs_dash_panel_title"><i class="bi bi-list-check vs_dash_panel_icon"></i> Aufgaben</div>
                        <template v-if="todosOffen.length > 0">
                            <a v-for="t in todosOffen" :key="t.id" class="vs_dash_panel_row" :href="'../tools/todo.php?todo_id=' + t.id" target="_blank">
                                <span>{{ t.bezeichnung }}</span>
                                <span class="date">{{ formatKurzDatum(t.ziel) }}</span>
                            </a>
                        </template>
                        <div v-else class="vs_dash_empty"><i class="bi bi-check-circle vs_dash_empty_icon"></i> Keine offenen Aufgaben</div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="vs_dash_panel">
                        <div class="vs_dash_panel_title"><i class="bi bi-box-seam vs_dash_panel_icon"></i> Bestellungen</div>
                        <template v-if="bestellungenOffen.length > 0">
                            <a v-for="b in bestellungenOffen" :key="b.id" class="vs_dash_panel_row" :href="'../tools/bestellung.php?bestellung_id=' + b.id" target="_blank">
                                <span>{{ b.lieferant_name || b.bestellart }}</span>
                                <span class="date">Ziel {{ formatKurzDatum(b.datum_ziel) }}</span>
                            </a>
                        </template>
                        <div v-else class="vs_dash_empty"><i class="bi bi-check-circle vs_dash_empty_icon"></i> Keine offenen Bestellungen</div>
                    </div>
                </div>
                <!-- Bekannte Verfalldaten aus Impfstoffstamm und Medikamentenzugängen. -->
                <div class="col-12" v-if="lagerVerfall.length > 0">
                    <div class="vs_dash_panel vs_start26_verfall">
                        <div class="vs_dash_panel_title"><i class="bi bi-exclamation-triangle vs_dash_panel_icon"></i> Medikamente und Impfstoffe: Verfalldatum prüfen</div>
                        <a v-for="v in lagerVerfall" :key="[v.typ, v.item_id, v.charge, v.verfalldatum].join(':')" class="vs_dash_panel_row" :href="verfallAusbuchungUrl(v)" target="_blank" title="Vorausgefüllte Ausbuchung öffnen">
                            <span>{{ v.bezeichnung }}<template v-if="v.charge"> · Charge {{ v.charge }}</template></span>
                            <span class="date" :class="v.abgelaufen ? 'text-danger fw-bold' : 'vs_start26_verfall_bald'">
                                {{ v.abgelaufen ? 'abgelaufen seit ' : (v.rest_tage === 0 ? 'läuft heute ab · ' : 'läuft ab ') }}{{ formatKurzDatum(v.verfalldatum) }}{{ v.verfalldatum.slice(2, 4) }}
                            </span>
                        </a>
                    </div>
                </div>
            </div>

            <div class="vs_start26_tierlabel" style="margin-top: 1.1rem;">Hintergrund</div>
            <div class="vs_start26_chatstrip" :class="{ 'is-open': !chatCollapsed }">
                <button class="vs_start26_chatstrip_toggle" @click="toggleChatStrip">
                    <i class="bi bi-chat-dots"></i> Team-Chat
                    <span class="vs_start26_badge">{{ onlineUserCount }} online</span>
                    <i class="bi bi-chevron-down chev"></i>
                </button>
                <div class="vs_start26_chatstrip_body" v-show="!chatCollapsed">
                    <div>
                        <div class="vs_start26_chatlog" ref="chatLog" v-html="chatHtml"></div>
                        <div class="vs_start26_chat_input_row">
                            <input type="text" name="input" v-model="chatInput" placeholder="Bitte tippe hier" :title="chatTooltip" @keyup.enter="sendChat">
                            <button type="button" @click="sendChat">Senden</button>
                        </div>
                    </div>
                    <div class="vs_start26_online">
                        <h4>Team online</h4>
                        <div v-html="onlineUsersHtml"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/vue/dist/vue.global.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../vs_office_inc/app.js?v=<?php echo $vs_app26_js_version; ?>"></script>
    <script>
        const { createApp } = Vue;
        const TODAY = <?php echo json_encode($heute); ?>;
        const USER_KURZ = <?php echo json_encode($user_kurz); ?>;
        const USER_CHAT_COLOR = <?php echo json_encode($user_chat_color); ?>;
        const CHAT_TOOLTIP = <?php echo json_encode($chat_tooltip); ?>;
        const CHAT_TEXT_REFRESH = <?php echo (int)$chat_text_refresh; ?>;
        const CHAT_USER_REFRESH = <?php echo (int)$chat_user_refresh; ?>;
        const HERO_REFRESH = 30000;
        // Aktive Erweiterungsmodule (vs_lib/module.php): Kacheln mit "modul" nur bei aktivem Modul
        const VS_MODULE = <?php require_once __DIR__ . '/../vs_lib/module.php'; echo json_encode(vs_module_status()); ?>;

        createApp({
            mixins: [app26Mixin],
            data() {
                return {
                    tiles: [
                        { icon: 'bi bi-search', label: 'Karteikarte suchen', href: '../kartei/kartei-suchen.php' },
                        { icon: 'bi bi-calendar3', label: 'Terminkalender', href: '../tools/termin.php', isNew: true },
                        { icon: 'bi bi-cash-coin', label: 'Kasse / Tagesabrechnung', href: '../tools/kasse.php' },
                        { icon: 'bi bi-arrow-left-right', label: 'Kassenbewegungen', href: '../tools/kassenbewegung.php' },
                        { icon: 'bi bi-graph-up', label: 'Umsatz / Exportlisten', href: '../tools/zahlung-abgabe.php' },
                        { icon: 'bi bi-flask', label: 'scil vIP einlesen', href: '../tools/scilvip-import.php', modul: 'scilvip' },
                    ].filter(t => !t.modul || VS_MODULE[t.modul]),
                    now: new Date(),
                    termineHeute: [],
                    wartezimmer: [],
                    todos: [],
                    bestellungen: [],
                    lagerVerfall: [],
                    rueckrufe: [],
                    today: TODAY,
                    chatHtml: '',
                    onlineUsersHtml: '',
                    chatInput: '',
                    chatCollapsed: true,
                    chatTooltip: CHAT_TOOLTIP,
                    loadingHero: true,
                    message: null,
                };
            },
            computed: {
                termineHeuteSorted() {
                    return [...this.termineHeute].sort((a, b) => a.start_zeit.localeCompare(b.start_zeit));
                },
                naechsterTermin() {
                    const nowMs = this.now.getTime();
                    return this.termineHeuteSorted.find(t => {
                        if (t.status === 'abgesagt' || t.status === 'nicht_erschienen') return false;
                        const end = this.terminStart(t).getTime() + t.dauer_min * 60000;
                        return end > nowMs;
                    }) || null;
                },
                minutenBisNaechsterTermin() {
                    if (!this.naechsterTermin) return null;
                    return Math.round((this.terminStart(this.naechsterTermin).getTime() - this.now.getTime()) / 60000);
                },
                restlicheTermine() {
                    if (!this.naechsterTermin) return this.termineHeuteSorted;
                    return this.termineHeuteSorted.filter(t => t.id !== this.naechsterTermin.id);
                },
                todosOffen() {
                    return this.todos.filter(t => !t.erledigt);
                },
                bestellungenOffen() {
                    return this.bestellungen.filter(b => b.status < 1);
                },
                rueckrufeOffen() {
                    return [...this.rueckrufe].sort((a, b) => a.faellig_am.localeCompare(b.faellig_am) || a.id - b.id);
                },
                onlineUserCount() {
                    const rows = (this.onlineUsersHtml.match(/<tr>/g) || []).length;
                    return Math.max(rows - 1, 0);
                },
            },
            methods: {
                verfallAusbuchungUrl(artikel) {
                    const params = new URLSearchParams({
                        typ: artikel.typ, item_id: artikel.item_id, ausbuchung: 'verfall',
                        charge: artikel.charge, verfalldatum: artikel.verfalldatum,
                    });
                    return `../tools/lagerbestand.php?${params}`;
                },
                terminStart(t) {
                    return new Date(TODAY + 'T' + t.start_zeit + ':00');
                },
                isTerminMuted(t) {
                    if (t.status === 'abgesagt' || t.status === 'nicht_erschienen') return true;
                    return this.terminStart(t).getTime() + t.dauer_min * 60000 <= this.now.getTime();
                },
                formatCountdown(min) {
                    if (min === null) return '';
                    if (min <= 0) return 'läuft gerade';
                    if (min < 60) return `in ${min} Min.`;
                    return `in ${Math.floor(min / 60)} Std. ${min % 60} Min.`;
                },
                formatKurzDatum(iso) {
                    if (!iso) return '';
                    const [y, m, d] = iso.split('-');
                    return `${d}.${m}.`;
                },
                rueckrufDatumText(iso) {
                    const tage = Math.round((Date.parse(iso + 'T00:00:00Z') - Date.parse(this.today + 'T00:00:00Z')) / 86400000);
                    if (tage < 0) return tage === -1 ? 'gestern' : `${Math.abs(tage)} Tage überfällig`;
                    if (tage === 0) return 'heute';
                    if (tage === 1) return 'morgen';
                    return this.formatKurzDatum(iso);
                },
                async loadHero() {
                    this.now = new Date();
                    const [t, w, td, b, v, rr] = await Promise.allSettled([
                        this.apiFetch(`../tools/termin-api.php?action=termin/list&von=${TODAY}&bis=${TODAY}`),
                        this.apiFetch('../tools/wartezimmer-api.php?action=wartezimmer/list'),
                        this.apiFetch('../tools/todo-api.php?action=todo/list'),
                        this.apiFetch('../tools/bestellung-api.php?action=bestellung/list'),
                        this.apiFetch('../tools/lagerbestand-api.php?action=verfall/alle'),
                        this.apiFetch('../tools/rueckruf-api.php?action=rueckruf/list&status=offen'),
                    ]);
                    if (t.status === 'fulfilled' && t.value.ok) this.termineHeute = await t.value.json();
                    if (w.status === 'fulfilled' && w.value.ok) this.wartezimmer = await w.value.json();
                    if (td.status === 'fulfilled' && td.value.ok) this.todos = await td.value.json();
                    if (b.status === 'fulfilled' && b.value.ok) this.bestellungen = await b.value.json();
                    if (v.status === 'fulfilled' && v.value.ok) this.lagerVerfall = await v.value.json();
                    if (rr.status === 'fulfilled' && rr.value.ok) this.rueckrufe = await rr.value.json();
                    this.loadingHero = false;
                },
                scrollChatToBottom() {
                    this.$nextTick(() => {
                        const el = this.$refs.chatLog;
                        if (el) el.scrollTop = el.scrollHeight;
                    });
                },
                async sendChat() {
                    const text = this.chatInput;
                    if (!text || !text.trim()) return;
                    try {
                        const body = new URLSearchParams({ text, user_kurz: USER_KURZ, color: USER_CHAT_COLOR });
                        const res = await fetch('../home/handlechat.php?action=a_after_input', { method: 'POST', body });
                        const data = await res.json();
                        if (data.success === 'ok') {
                            this.chatHtml = data.inner_html;
                            if (data.clear_input == 1) this.chatInput = '';
                            this.scrollChatToBottom();
                        }
                    } catch (error) { /* Sitzung evtl. abgelaufen - Tick einfach überspringen */ }
                },
                async refreshChat() {
                    try {
                        const res = await fetch('../home/handlechat.php?action=a_refresh');
                        const data = await res.json();
                        if (data.success === 'ok') {
                            this.chatHtml = data.inner_html;
                            this.scrollChatToBottom();
                        }
                    } catch (error) { /* still, siehe Kopfkommentar */ }
                },
                async refreshOnlineUsers() {
                    try {
                        const res = await fetch(`../home/handlechat.php?action=a_user_refresh&user_kurz=${encodeURIComponent(USER_KURZ)}&color=${encodeURIComponent(USER_CHAT_COLOR)}`);
                        const data = await res.json();
                        if (data.success === 'ok') this.onlineUsersHtml = data.inner_html_user;
                    } catch (error) { /* still */ }
                },
                toggleChatStrip() {
                    this.chatCollapsed = !this.chatCollapsed;
                    try { localStorage.setItem('vs_start26_chat_open', this.chatCollapsed ? '' : '1'); } catch (error) { /* localStorage evtl. gesperrt - Praeferenz faellt dann auf Default zurueck */ }
                    if (!this.chatCollapsed) this.scrollChatToBottom();
                },
            },
            mounted() {
                try { this.chatCollapsed = localStorage.getItem('vs_start26_chat_open') !== '1'; } catch (error) { /* siehe toggleChatStrip */ }
                this.loadHero();
                this.refreshChat();
                this.refreshOnlineUsers();
                setInterval(() => this.loadHero(), HERO_REFRESH);
                setInterval(() => this.refreshChat(), CHAT_TEXT_REFRESH);
                setInterval(() => this.refreshOnlineUsers(), CHAT_USER_REFRESH);
            },
        }).mount('#app');
    </script>
</body>
</html>
