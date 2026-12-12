<?php
/*
 *      bs_visual_objects.php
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

//2015-02-26 Klaus Munsteiner: Neues Design Version 1.8

// 2014-09-11 KM: Fuer PHP 5.5.9 angepasst.
//2015-02-26 Klaus Munsteiner: Neues Design Version 1.8

// 2014-09-11 KM: Fuer PHP 5.5.9 angepasst.

// Aufgeteilt am 22.11.2026, Inhalt unveraendert. Reihenfolge wegen der Vererbung beibehalten.
define('BS_VISUAL_OBJECTS', true);
require_once __DIR__ . '/bs_visual/meldungen.php';
require_once __DIR__ . '/bs_visual/basis.php';
require_once __DIR__ . '/bs_visual/bilder.php';
require_once __DIR__ . '/bs_visual/tabelle.php';
require_once __DIR__ . '/bs_visual/inhalt.php';

//----------------------------------------------------------------------------------------------
class bs_page_begin
{
 public $title;
 public $inc_head;
 public $inc_body;
 public $path;
 public $bgimg;
 public $onload;
 public $cookiename;
 public $cookievalue;
 public $cookietime;
 public $onbeforeunload;
 public $inchead;
 public $incbody;
  
 public function __construct($inputtitle,$path="",$inc_head="head.inc",
                        $inc_body="body.inc",$inputcookievalue="")
 {
  $this->title=$inputtitle;
  $this->onload="";
  $this->onbeforeunload="";  
  $this->path=$path; 
  $this->inchead=$inc_head;
  $this->incbody=$inc_body;
  $this->cookiename=$this->title;
  $this->cookievalue=$inputcookievalue;
  $this->cookietime=3600;
 }
 
 public function write()
 {
 	if ($this->cookievalue != "")
  {
   setcookie("$this->cookiename","$this->cookievalue",time()+$this->cookietime);
  }		
  //eigentliche Seite
  //2012-01-10 KM: DOCTYPE eingefuegt
  echo'<!doctype html>
  <html lang="de">';
  echo"<head>";
  echo"<title>$this->title </title>";
  

  //2015-01-01 KM TEST: Die Metadaten muessen in die entsprechende head.inc und head_kartei.inc rein!

  
  include($this->inchead);
  echo"</head>";
  include($this->incbody);
 }
 
 public function set_bg_img($bgimg)
 {
  $this->bgimg=$bgimg;	
 }	
 
}

//----------------------------------------------------------------------------------------------
class bs_page_down_begin
{
    public $title;
    public $inc_head;
    public $inc_body;
    public $path;
    public $bgimg;
    public $onload;
    public $cookiename;
    public $cookievalue;
    public $cookietime;
    public $onbeforeunload;
    public $inchead;
    public $incbody;
   
    
    public function __construct($inputtitle,$path="",$inc_head="head_down.inc",
        $inc_body="body.down",$inputcookievalue="")
    {
        $this->title=$inputtitle;
        $this->onload="";
        $this->onbeforeunload="";
        $this->path=$path;
        $this->inchead=$inc_head;
        $this->incbody=$inc_body;
        $this->cookiename=$this->title;
        $this->cookievalue=$inputcookievalue;
        $this->cookietime=3600;
    }
    
    public function write()
    {
        if ($this->cookievalue != "")
        {
            setcookie("$this->cookiename","$this->cookievalue",time()+$this->cookietime);
        }
        //eigentliche Seite
        //2012-01-10 KM: DOCTYPE eingefuegt
        // 20221120 DW raus wg bootstrap
        //<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN" "http://www.w3.org/TR/html4/loose.dtd">
        //<html lang="de">
        echo'<!doctype html>
        <html lang="de">';
        echo"<head>";
        echo"<title>$this->title </title>";
        
        
        //2015-01-01 KM TEST: Die Metadaten muessen in die entsprechende head.inc und head_kartei.inc rein!
        
        
        include($this->inchead);
        echo"</head>";
        echo"<body background=\"$this->bgimg\" onload=\"$this->onload\"  onbeforeunload=\"$this->onbeforeunload\" >";
        include($this->incbody);
    }
    
    public function set_bg_img($bgimg)
    {
        $this->bgimg=$bgimg;
    }
    
}

//******************************************************************

class bs_page_end
{
  public $path;
  public $incfoot;
 public function __construct($path="",$inc_foot="foot.inc")
 {
  $this->path=$path;
  $this->incfoot=$inc_foot;
 }
 
 public function write()
 {
  include($this->incfoot); 
  echo"</body></html>";
 }
}
/*-------------------------------------------------------------------------*/

class bs_page_down_end
{
    public $path;
    public $incfoot;
    public function __construct($path="",$inc_foot="foot_down.inc")
    {
        $this->path=$path;
        $this->incfoot=$inc_foot;
    }
    
    public function write()
    {
        include($this->incfoot);
        echo"</body></html>";
    }
}

//______________________________________________________________________________________________________________________
 
?>
