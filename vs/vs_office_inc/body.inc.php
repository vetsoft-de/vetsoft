<?php
//Bootstrap
//Entweder man benutzt die Version direkt aus dem Web oder lokale
echo"<script language=\"JavaScript\" src=\"../vs_office_inc/validate.js\"></script>";
//echo '<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>';
echo '<script src="../node_modules/jquery/dist/jquery.min.js"></script>';
//echo"<script src=\"https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js\" integrity=\"sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4\" crossorigin=\"anonymous\"></script>";
echo"<script src=\"../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js\"></script>";

echo '<!-- Datepicker JavaScript -->';
echo '<script src="../node_modules/bootstrap-datepicker/dist/js/bootstrap-datepicker.min.js"></script>';
//echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/js/bootstrap-datepicker.min.js"></script>';

include ("bs_navbar.php");
echo '<div class="container justify-content-center border-1 bg-secondary bg-opacity-50">';
//js Skripte fuer vs
echo"<script language=\"javascript\" src=\"../kartei/datepicker.js\"></script>";

//body_login.inc
//Bootstrap
//Entweder man benutzt die Version direkt aus dem Web oder lokale
echo"<script language=\"JavaScript\" src=\"../vs_office_inc/validate.js\"></script>";
//echo '<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>';
echo '<script src="../node_modules/jquery/dist/jquery.min.js"></script>';
//echo"<script src=\"https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js\" integrity=\"sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4\" crossorigin=\"anonymous\"></script>";
echo"<script src=\"../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js\" integrity=\"sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4\" crossorigin=\"anonymous\"></script>";
//Eigentlicher Body
echo '<div class="container text-center ">';
echo '<div class="row justify-content-center bg-secondary bg-opacity-50">';

//head.inc
//bootstrap
//echo"<link href=\"https://cdn.jsdelivr.net/npm/bootstrap@5.2.2/dist/css/bootstrap.min.css\" rel=\"stylesheet\" integrity=\"sha384-Zenh87qX5JnK2Jl0vWa8Ck2rdkQ2Bzep5IDxbcnCeuOxjzrPF/et3URy9Bv1WTRi\" crossorigin=\"anonymous\">";
echo '<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">';

//echo '<!-- Datepicker CSS -->';
//echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/css/bootstrap-datepicker3.min.css">';
echo '<link rel="stylesheet" href="../node_modules/bootstrap-datepicker/dist/css/bootstrap-datepicker3.min.css">';

echo"<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">";
echo"<meta charset=\"utf-8\">";

//head_kartei.inc
//bootstrap
//echo"<link href=\"https://cdn.jsdelivr.net/npm/bootstrap@5.2.2/dist/css/bootstrap.min.css\" rel=\"stylesheet\" integrity=\"sha384-Zenh87qX5JnK2Jl0vWa8Ck2rdkQ2Bzep5IDxbcnCeuOxjzrPF/et3URy9Bv1WTRi\" crossorigin=\"anonymous\">";
echo '<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">';

//echo '<!-- Datepicker CSS -->';
//echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/css/bootstrap-datepicker3.min.css">';
echo '<link rel="stylesheet" href="../node_modules/bootstrap-datepicker/dist/css/bootstrap-datepicker3.min.css">';

echo"<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">";

//head_wartezimmer.inc
//bootstrap
//echo"<link href=\"https://cdn.jsdelivr.net/npm/bootstrap@5.2.2/dist/css/bootstrap.min.css\" rel=\"stylesheet\" integrity=\"sha384-Zenh87qX5JnK2Jl0vWa8Ck2rdkQ2Bzep5IDxbcnCeuOxjzrPF/et3URy9Bv1WTRi\" crossorigin=\"anonymous\">";
echo '<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">';

//echo '<!-- Datepicker CSS -->';
//echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/css/bootstrap-datepicker3.min.css">';
echo '<link rel="stylesheet" href="../node_modules/bootstrap-datepicker/dist/css/bootstrap-datepicker3.min.css">';

echo"<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">";
echo"<meta charset=\"utf-8\">";

include_once "config.inc.php";
$wz_refresh_time=wz_refresh_time; //in Sekunden
echo"<meta http-equiv=\"refresh\" content=\"$wz_refresh_time;URL=wartezimmer.php?action=a_browse\">";
?>  
