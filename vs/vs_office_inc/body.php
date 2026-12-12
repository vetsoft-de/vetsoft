<?php
//  echo"<script language=\"JavaScript\" src=\"../vs_office_inc/validate.js\"></script>";
//echo '<div class="container text-center">';
echo '<div class="container border-1 bg-secondary bg-opacity-50">';
//echo '<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>';
echo '<script src="../node_modules/jquery/dist/jquery.min.js"></script>';
//echo"<script src=\"https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js\" integrity=\"sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4\" crossorigin=\"anonymous\"></script>";
echo"<script src=\"../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js\" integrity=\"sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4\" crossorigin=\"anonymous\"></script>";
include("bs_navbar.php");
//echo '<div class="row border-1 bg-secondary bg-opacity-50 ">';
// test kann weg 
//echo '<div class="p-3 bg-gray-300">';

echo '<!-- Markup für den datepicker -->';
echo '<div class="form-group">';
echo '<label for="example-datepicker">Wähle ein Datum</label>';
echo '<div class="input-group">';
echo '<input type="text" class="form-control" id="example-datepicker" placeholder="YYYY-MM-DD">';
echo '<div class="input-group-append">';
echo '<span class="input-group-text"><i class="fas fa-calendar"></i></span>';
echo '</div>';
echo '</div>';
echo '</div>';
echo '';
echo '<!-- Skript zum Initialisieren des datepickers -->';
echo '<script>';
echo '$(document).ready(function() {';
echo '$(\'#example-datepicker\').datepicker();';
echo '});';
echo '</script>';
echo '';


?>  
