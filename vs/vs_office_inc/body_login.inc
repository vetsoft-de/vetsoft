<?php
// Eigener, ruhiger Wrapper fuer Login/Willkommen/Ersteinrichtung statt des
// generischen bg-secondary-Grautons aus body.inc (siehe Design-Kritik
// 2026-07-12, vs_office_inc/entry.css) - nur diese drei Seiten nutzen
// body_login.inc, der Rest der App (body.inc) ist unveraendert.
echo '<div class="vs_entry_page">';
//Bootstrap
//Entweder man benutzt die Version direkt aus dem Web oder lokale
echo"<script language=\"JavaScript\" src=\"../vs_office_inc/validate.js\"></script>";
//echo '<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>';
echo '<script src="../node_modules/jquery/dist/jquery.min.js"></script>';
//echo"<script src=\"https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js\" integrity=\"sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4\" crossorigin=\"anonymous\"></script>";
echo"<script src=\"../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js\"></script>";
?>  