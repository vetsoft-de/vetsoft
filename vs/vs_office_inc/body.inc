<?php
// 2026-08-05 DW: Das Lernversions-Banner wird jetzt in bs_navbar.php
// ausgegeben (direkt unten included) statt hier - body.inc binden nur die
// klassischen Seiten ein, die Vue-Seiten dagegen nicht, dort fehlte der
// Hinweis deshalb komplett. bs_navbar.php nutzen beide Oberflaechen.
echo '<div class="container border-1 bg-secondary bg-opacity-50">';
include ("bs_navbar.php");
//echo '<div class="container justify-content-center border-1 bg-secondary bg-opacity-50">';
//Bootstrap
//Entweder man benutzt die Version direkt aus dem Web oder lokale
echo"<script language=\"JavaScript\" src=\"../vs_office_inc/validate.js\"></script>";
//echo '<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>';
echo '<script src="../node_modules/jquery/dist/jquery.min.js"></script>';
//echo"<script src=\"https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js\" integrity=\"sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4\" crossorigin=\"anonymous\"></script>";
echo"<script src=\"../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js\"></script>";

echo '<!-- Datepicker JavaScript -->';
echo '<script src="../node_modules/vanillajs-datepicker/dist/js/datepicker.min.js"></script>';
echo '<script src="../node_modules/vanillajs-datepicker/dist/js/locales/de.js"></script>';


//js Skripte fuer vs
echo"<script language=\"javascript\" src=\"../kartei/datepicker.js\"></script>";
echo"<script language=\"javascript\" src=\"../kartei/patient_tabs.js\"></script>";
?>  
