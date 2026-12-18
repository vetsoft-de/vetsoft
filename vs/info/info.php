<?php
/*
 *      info.php
 *      
 *      Copyright (C)  2005 - 2012 © Dr. Norbert Klumpp
 *      
 *      Copyright (C)  2013 - 2015 © Vetsoft Office Projekt <http://www.http://www.vetsoft.de/>
 *                     Dirk Walter (DW),
 *                     Klaus Munsteiner (KM), 
 *                     Markus Angeli (MA)
 *      
 *      This program is free software; you can redistribute it and/or modify
 *      it under the terms of the GNU General Public License as published by
 *      the Free Software Foundation; either version 2 of the License, or
 *      (at your option) any later version.
 *      
 *      This program is distributed in the hope that it will be useful,
 *      but WITHOUT ANY WARRANTY; without even the implied warranty of
 *      MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *      GNU General Public License for more details.
 *      
 *      You should have received a copy of the GNU General Public License
 *      along with this program; if not, write to the Free Software
 *      Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston,
 *      MA 02110-1301, USA.
 */

 include_once "../vs_lib/bs_visual_objects.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_office_inc/vs_functions.php";
//2015-08-24 KM: Versionsnummer aus vs_version.inc.php;
include_once "../vs_office_inc/vs_version.inc.php";
//Login Formular (zum Wiedereinloggen nach Ablauf des SESSION_COOKIES
include_once "../home/login_function.php";

$db = new vs_db();
$db->connect();

office_login($db);

//2015-08-24 KM: Datenbank-Version abfragen
$db->query("Select db_version from vs_db_version where db_version_aktiv = '1'");
$row=$db->fetch_row();
$db_version=$row[0];
$db->free_result();


$db->close();
$seitentitel = 'Über Vetsoft Office';
require '../vs_office_inc/praxis-kopf.inc.php';
?>
<main class="container py-4">
    <div class="row g-3">
        <section class="col-lg-7">
            <div class="form-card h-100">
                <h1 class="h3 text-primary">Vetsoft Office</h1>
                <p class="lead">Praxisverwaltung für Tierärztinnen und Tierärzte</p>
                <p>Entwickelt von Dr. Norbert Klumpp in Andernach. Heute führen Dirk Walter und Markus Angeli das Projekt unter der GNU GPL fort.</p>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-primary" href="../hilfe/handbuch.html">Handbuch</a>
                    <a class="btn btn-outline-primary" href="https://github.com/vetsoft-de/vetsoft">Quellcode auf GitHub</a>
                    <a class="btn btn-outline-primary" href="https://www.vetsoft.de/">Projektseite</a>
                </div>
                <blockquote class="border-start border-3 border-primary ps-3 mt-4 mb-0 text-muted">
                    Mein besonderer Dank und mein Respekt gehören der Linux-Community und den vielen Open-Source-Entwicklern, ohne deren freiwillige Arbeit die Entwicklung dieses Programmes nicht möglich gewesen wäre.
                    <footer class="small mt-2">Dr. Norbert Klumpp</footer>
                </blockquote>
            </div>
        </section>
        <section class="col-lg-5">
            <div class="form-card h-100">
                <h2 class="h5">Systeminformationen</h2>
                <dl class="row gy-2">
                    <?php foreach (['Version' => vs_version, 'Build' => vs_build, 'PHP' => PHP_VERSION,
                                    'Datenbank (Ist)' => $db_version, 'Datenbank (Soll)' => db_version_soll] as $label => $wert): ?>
                        <dt class="col-7"><?= $label ?></dt>
                        <dd class="col-5 text-end mb-0"><?= htmlspecialchars((string)$wert) ?></dd>
                    <?php endforeach; ?>
                </dl>
                <hr>
                <h2 class="h6">Browser</h2>
                <p class="mb-0">Firefox, Chrome oder Chromium. Auf Android: Chrome oder Opera.</p>
            </div>
        </section>
    </div>
</main>
</body>
</html>
