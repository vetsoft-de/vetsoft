<?php
// Zahlen-, Datums-, Zeit- und Textformatierung, Datei-Upload. Teil von ../bs_form_objects.php, nur von dort eingebunden.
if (!defined('BS_FORM_OBJECTS')) { http_response_code(404); exit; }

//Punkt nach Komma in Dezimalzahl
function ptc($f)
{
  $f=@str_replace(".",",",$f);	
  return $f;
}
//Komma nach Punkt in Dezimalzahl
function ctp($f)
{
  $f= @str_replace(",",".",$f);	
  return $f;
}

//laedt Dateien hoch
function upload($fileeditname,$uploaddir,$filename )
{
 $temp= $_FILES["$fileeditname"]["tmp_name"];
 
 $error="";
 if ($temp!="")	
 {
 if(!isset($_FILES["$fileeditname"]))
	{
	 $error="Fehler beim Hochladen.Die Datei ist m&ouml;glicherweise zu gro&szlig; zum Hochladen";	    	 
	}
  else
    {
		//2014-12-04 KM: geaendert wg. undefined variable
		if (!isset($ext))
			{$ext = null;}
	 if (!copy($_FILES["$fileeditname"]["tmp_name"],($uploaddir.$filename.$ext)))
	  {
	   $error="Fehler beim Speichern($filename).Fehlende Berechtigung zum Schreiben auf dem Server ?";
	  }
	}
 return($error);	 
 }   	    
}	

function changedateformat($datum,$from,$to)
{
if (!isset($datum)){$datum="01.01.1777";} 	
 switch ($from)
   {
	 case "dd.mm.yyyy":
		$day=substr($datum,0,2);
		$month=substr($datum,3,2);   
		$year=substr($datum,6,4);   
	 break;
	 //-------------------------------
	 case "yyyy-mm-dd":
		$day=substr($datum,8,2);
		$month=substr($datum,5,2);   
		$year=substr($datum,0,4);   
	 break;
	
   } // switch...
   
   
   switch ($to)
   {
	 case "dd.mm.yyyy":
	   $datum=$day.".".$month.".".$year;
	   return $datum;	
	 break;
	 //-------------------------------
	 case "yyyy-mm-dd":
	    $datum=$year."-".$month."-".$day;	
		return $datum;
	 break;
	 //------------------------------- Datumsformat für DATEV hinzugefügt am 05.03.2017 MA
	 case "ddmm":
	    $datum=$day.$month;	
		return $datum;
	 break;
	 
   } // switch...
 	
}

function get_month($date,$format)
{
	switch ($format)
   {
		case "dd.mm.yyyy":
			$month=substr($date,3,2);   
		break;
		//-------------------------------
		case "yyyy-mm-dd":
			$month=substr($date,5,2);   
		break;
	} // switch
	return $month;
}	

function get_year($date,$format)
{
	switch ($format)
   {
		case "dd.mm.yyyy":
			$year=substr($date,6,4);   
		break;
		//-------------------------------
		case "yyyy-mm-dd":
			$year=substr($date,0,4);   
		break;
	} // switch
	return $year;
}	

function get_day($date,$format)
{
	switch ($format)
   {
		case "dd.mm.yyyy":
			$day=substr($date,0,2);
		break;
		//-------------------------------
		case "yyyy-mm-dd":
			$day=substr($date,8,2);
		break;
	} // switch
	return $day;
}	



function d_db2dis(&$datum,$dis=disdate,$db=dbdate)
{
  $datum=changedateformat($datum,$db,$dis);	
  return $datum;
}

function d_dis2db(&$datum,$dis=disdate,$db=dbdate)
{
 $datum=changedateformat($datum,$dis,$db);	
 return $datum;
}


//gibt das heutige Datum zurueck    	    
function today($to=disdate)
 {
   $date = getDate();
   foreach($date as $item=>$value)
   {
    if ($value < 10)  $date[$item] = "0".$value;
   }
   
   switch ($to)
   {
	 case "dd.mm.yyyy":
	   return $date['mday'].".".$date['mon'].".".$date['year'];
	 break;
	 //-------------------------------
	 case "yyyy-mm-dd":
		return $date['year']."-".$date['mon']."-".$date['mday'];
	 break;
	 
   } // switch...
 }
 
 

function date2str($datum,$form=disdate)
{
   switch ($form)
   {
	 case "dd.mm.yyyy":
	   //return strftime("%d.%m.%Y",$datum);
     return date('d.m.Y', $datum);
	 break;
	 //-------------------------------
	 case "yyyy-mm-dd":
	   //return strftime("%Y-%m-%d",$datum);
     return date('Y-m-d', $datum);
	 break;
   }
}

function str2date($datestring,$form=disdate)
{
   //2026-07-09 DW: gleiche Absicherung wie in changedateformat() darueber -
   //sonst PHP-8.1-Deprecation, wenn ein Datumsfeld (z.B. beim Patienten) leer/null ist
   if (!isset($datestring)) {$datestring="01.01.1777";}
   switch ($form)
   {
	 case "dd.mm.yyyy":
	    return mktime (0,0,0,intval(substr($datestring,3,2)),intval(substr($datestring,0,2)),
                             intval(substr($datestring,6,4)));   //,int Monat [, int Tag [, int Jahr );
     break;
	 //-------------------------------
	 case "yyyy-mm-dd":
	    return mktime (0,0,0,intval(substr($datestring,5,2)),intval(substr($datestring,8,2)),
                             intval(substr($datestring,0,4)));   //,int Monat [, int Tag [, int Jahr );
	 break;
   }
}



function alterdate($datestring,$days,$form=disdate)
{
  $datestring=date2str(str2date($datestring,$form)+(86400*$days),$form);		
  return $datestring; 
}


 //gibt augenblickliche Zeit an    
function now($to=distime)
 {
   switch ($to)
   {
	 case "hh.mm h":
	   //return strftime("%H.%M h",time());
     return date('H:i H', time());
	 break;
	 //-------------------------------
	 case "hh:mm:ss":
		//return strftime("%H:%M:%S",time());
    return date('H:i:s', time());
	 break;
	 
   } // switch...
 }
 
function changetimeformat($time,$from,$to)
{
 	
 switch ($from)
   {
	 case "hh.mm h":
		$hour=substr($time,0,2);
		$min=substr($time,3,2);   
		$sec="00";  
	 break;
	 //-------------------------------
	 case "hh:mm:ss":
		$hour=substr($time,0,2);
		$min=substr($time,3,2);   
		$sec=substr($time,5,4);   
	 break;
	
   } // switch...
   switch ($to)
   {
	 case "hh.mm h":
	   $time=$hour.".".$min." h";
	   return $time;	
	 break;
	 //-------------------------------
	 case  "hh:mm:ss":
	    $time=$hour.":".$min.":".$sec;	
		return $time;
	 break;
	 
   } // switch...
 	
}
 
function t_db2dis(&$time,$dis=distime,$db=dbtime)
{
  $time=changetimeformat($time,$db,$dis);	
  return $time;
}

function t_dis2db(&$time,$dis=distime,$db=dbtime)
{
 $time=changetimeformat($time,$dis,$db);	
 return $time;
}

//gibt Systemformat im Displayformat aus
function t_2dis($time,$dis=distime)
{
  switch ($dis)
   {
	 case "hh.mm h":
	   //return strftime("%H.%M h",$time);
     return date('H.i H', time());
	 break;
	 //-------------------------------
	 case "hh:mm:ss":
		//return strftime("%H:%M:%S",$time);
    return date('H:i:s', time());
	 break;
	} 
}

function s_fill_right($str,$length,$zeichen=" ")
{
  //$i=$length-strlen($str);
  $i=$length-mb_strlen($str);
  if($i>0)
  {
   $hs="";
   for($v=0;$v<=$i;$v++)
   $hs.=$zeichen;
  }  
  $str=$str.$hs;
  return $str;
}

function s_fill_left($str,$length,$zeichen=" ")
{
  //$i=$length-strlen($str);
  $i=$length-mb_strlen($str);
  if($i>0)
  {
   $hs="";
   for($v=0;$v<=$i;$v++)
   $hs.=$zeichen;
  }  
  $str=$hs.$str;
  return $str;
}
