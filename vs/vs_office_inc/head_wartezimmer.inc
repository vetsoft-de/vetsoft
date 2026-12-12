<?php

//bootstrap
//echo"<link href=\"https://cdn.jsdelivr.net/npm/bootstrap@5.2.2/dist/css/bootstrap.min.css\" rel=\"stylesheet\" integrity=\"sha384-Zenh87qX5JnK2Jl0vWa8Ck2rdkQ2Bzep5IDxbcnCeuOxjzrPF/et3URy9Bv1WTRi\" crossorigin=\"anonymous\">";
echo '<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">';

//echo '<!-- Datepicker CSS -->';
echo '<link rel="stylesheet" href="../node_modules/vanillajs-datepicker/dist/css/datepicker-bs5.min.css">';

echo '<link rel="stylesheet" href="../vs_office_inc/kartei.css">';

echo"<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">";
echo"<meta charset=\"utf-8\">";

include_once "config.inc.php";
$wz_refresh_time=wz_refresh_time; //in Sekunden
echo"<meta http-equiv=\"refresh\" content=\"$wz_refresh_time;URL=wartezimmer.php?action=a_browse\">";
?> 
