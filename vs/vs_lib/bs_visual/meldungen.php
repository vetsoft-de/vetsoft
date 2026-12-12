<?php
// Meldungen und kleine JavaScript-Helfer. Teil von ../bs_visual_objects.php, nur von dort eingebunden.
if (!defined('BS_VISUAL_OBJECTS')) { http_response_code(404); exit; }


function alert($text)
{
 //bildet die gleichnamige Javascript Funktion nach	 
 $text=str_replace ("\n", "<br>", $text);
 $text=str_replace ("\r", "", $text);
 echo "<script language=\"javascript\">";
 echo "alert('$text')";	
 echo  "</script>";
}

function alert1($text)
{
 //bildet die gleichnamige Javascript Funktion nach	 
 //$text=str_replace ("\n", "<br>", $text);
 //$text=str_replace ("\r", "", $text);
 echo "<script language=\"javascript\">";
 echo "alert(`$text`)";	
 echo  "</script>";
}

function new_window($url,$width,$height,$left,$top,$menu="no",$name="Fenster1")
{
 //2014-10-17 KM: Aenderung fuer all_tab_v2
 //kapselt die javascript function window.open() und oeffnet ein neues Fenster
 echo"<script type=\"text/javascript\">";
 echo"window.open('$url','$name','width=$width,height=$height,left=$left,top=$top,menubar=$menu');";
 echo"</script>";
}


//2014-12-16 KM: Aenderung fuer all_tab_v2
//NEU: function new_tab
function new_tab($url)
{
 //kapselt die javascript function window.open() und oeffnet einen neuen TAB
 echo"<script type=\"text/javascript\">";
 echo"window.open('$url');";
 echo"</script>";
}


function error_row($text)
{
 //gibt eine  Error-div aus
 $d= new bs_div("","","","","id_error_row");
 $d->add(new bs_img("error","../img/error.gif",""));
 $d->add(new bs_text("<br>{$text}<br>"));
 $onclick="document.getElementsByName('id_error_row')[0].style.visibility='hidden';" ;
 $d->add(new bs_click_img("Schliessen","../img/close.gif",$onclick));
 $d->write();   
}

function info_row($text)
{
 //gibt eine  info-div aus
 $d= new bs_div("","","","","id_info_row");
 $d->add(new bs_img("info","../img/info_24.gif",""));
 $d->add(new bs_text($text."<br><br>"));
 $onclick="document.getElementsByName('id_info_row')[0].style.visibility='hidden';" ;
 $d->add(new bs_click_img("Schliessen","../img/close.gif",$onclick));
 $d->write();   
}

function warning_row($text)
{
 //gibt einen gelben Error-Balken aus
 $d= new bs_div();
 $d->add(new bs_action_img("warning","../img/warning.gif",""));
 $d->add(new bs_text($text));
 $d->write();   
}



function okay_or_not($text)
{
 // gibt ein Ok/Abbrechen Fenster aus
 //bildet die Javascript confirm-Funktion nach	 
 $text=str_replace ("\n", "<br>", $text);
 $text=str_replace ("\r", "", $text);
 echo "<script language=\"javascript\">";
 echo "confirm('$text')";	
 echo  "</script>";
 //return x;
}
