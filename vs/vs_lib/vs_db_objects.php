<?php
/*
 *      vs_db_objects.php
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




  //  ***************************************************
  //  *Datenbank Objecte                                *
  //  ***************************************************

  //anwendungsspezifische Daten, werden vom Konstruktor eingelesen
  //alternativ kann der Konstruktor mit anderen Daten aufgerufen werden
  //falls z.B. zwischendurch mit einer anderen Datenbankverbindung gearbeitet wird
  
  // 2014-09-11 KM: Fuer PHP 5.5.9 angepasst.


include_once "vs_db_objects_inc.php"; //definiert den Standarddatenbankzugang
include_once __DIR__ . "/session_init.php";   // gehaerteter Session-Start (HttpOnly/SameSite/Strict Mode)
include_once __DIR__ . "/request_guard.php"; // ID-Parameter der Altseiten auf Ganzzahlen reduzieren
include_once __DIR__ . "/db_zugang.php";     // App-Rolle statt postgres, siehe integrationen/haertung/
  
class vs_field
{
  public $name;
  public $label;
  public $typ;
  public $len;
  public $formatstr;
  public $align;
  
  public function __construct()
  {
  	$this->name="";
  	$this->label="";
  	$this->typ="";
  	$this->len=0;
  	$this->formatstr="";
  	$this->align="left";
  }
}  
  
class vs_db
{
  //Zugang       //*****************************************************
  public $dbtyp;    //* nur noch "1" (PostgreSQL), Parameter bleibt fuer bestehende Aufrufe *
  public $dbname;   //*****************************************************
  public $host;
  public $port;
  public $user;
  public $pw;
  public $constring;
  //interner Gebrauch
  public $link;
  public $result;
  public $currentrow;
  public $fields;     //array mit vs_fields
  public $limitchar;  //Trennzeichen für stringfelder,z.B. function curr_row_as_string  
  public $olddata;    //Datensatz vor dem Ändern als string;
  public $numrows;
  public $sql;
  
  public function __construct($dbtyp=vs_dbtyp,$constring=null,$dbname=vs_dbname,$host=vs_host,$port=vs_port,$user=vs_user,$pw=vs_password)
  {
    $this->dbtyp = $dbtyp;
    $this->dbname= $dbname;
    $this->host = $host;
    $this->port = $port ;
    $this->user = $user;
    $this->pw = $pw;
    // kein explizit uebergebener constring: die aktive DB der Browser-Session
    // (Demo-/Lernversion oder neu angelegte Praxis) wird verwendet, falls die
    // lokale (nicht in Git versionierte) vs_db_objects_inc.php bereits die
    // zwei Verbindungen kennt. Bestandsinstallationen mit einer alten,
    // noch nicht migrierten vs_db_objects_inc.php haben diese Funktion
    // nicht - dort bleibt es unveraendert bei der einen vs_constring-Konstante.
    if ($constring !== null) {
        $this->constring = $constring;
    } elseif (function_exists('vs_active_constring')) {
        // Session hier gehaertet starten (die lokale vs_db_objects_inc.php nutzt sonst
        // nacktes session_start() ohne Cookie-Flags).
        if (session_status() === PHP_SESSION_NONE) {
            vs_session_start();
        }
        $this->constring = vs_active_constring();
    } else {
        $this->constring = vs_constring;
    }
    //intern
    $this->limitchar="#"; // # wird im normalen Text kaum vorkommen
    $this->sql="";
 }
 
  public function get_fields()
  
  {
   for ($i=0;$i<$this->num_fields();$i++)
   {
    $f1 = new vs_field;
    $f1->name = $this->field_name($i);
    $f1->len = $this->field_len($i); 
    $f1->typ = $this->field_type($i);
    $f1->label = ucfirst($this->field_name($i));
    $this->fields[$i]=$f1;
   }
  }
  
  public function curr_row_as_string()
  //gibt die aktuelle Zeile als String mit dem Trennzeichen limitchar zurueck
  //verwendet v.a. als Duplikat der Daten
  { 
  	if ($this->numrows>0)
  	{
   	  $s=implode($this->limitchar,$this->currentrow);
   	  return rawurlencode($s);
  	}
  	else return "";
  }	
  
  public function connect()
  {
    $this->link = pg_connect(vs_constring_mit_zugang($this->constring));
    pg_query($this->link, "set datestyle to german");
    return $this->link;
  }

  public function query($sql)
  {
    unset($this->result);
    //error_log('vetsoftdebugtrick: auskommentieren zum Debuggen SQL-Text: ' . $sql);
    $this->sql = $sql;
    $this->result = pg_query($this->link, $sql);
  }

  // Parametrisierte Variante von query(): $sql enthaelt Platzhalter $1,$2,...,
  // $params die zugehoerigen Werte. Verhindert SQL-Injection, da Werte nie in
  // den SQL-Text interpoliert werden.
  public function query_params($sql, $params = array())
  {
    unset($this->result);
    $this->result = pg_query_params($this->link, $sql, $params);
    // $this->sql wird von vs_db_table (vs_db_visual_objects.php) benutzt, um dieselbe
    // Abfrage ueber eine zweite Verbindung per query() erneut auszufuehren (Feldmetadaten).
    // Dafuer die Platzhalter hier sicher (escaped) zu echtem SQL expandieren, statt die
    // rohen $1,$2,... stehenzulassen, die query() nicht versteht.
    // In einem Durchgang ersetzen, damit ein "$2" innerhalb eines Werts unveraendert bleibt.
    $werte = array_values($params);
    $this->sql = preg_replace_callback('/\$(\d+)/', function ($treffer) use ($werte) {
      $index = (int)$treffer[1] - 1;
      if (!array_key_exists($index, $werte)) {
        return $treffer[0];
      }
      $value = $werte[$index];
      return ($value === null) ? "NULL" : pg_escape_literal($this->link, (string)$value);
    }, $sql);
  }

  public function last_error()
  {
    return pg_last_error($this->link);
  }

  public function num_rows()
  {
    return pg_num_rows($this->result);
  }

  public function num_fields()
  {
    return pg_num_fields($this->result);
  }

  public function field_name($nr)
  {
    return pg_field_name($this->result, $nr);
  }

  public function field_type($nr)
  {
    return pg_field_type($this->result, $nr);
  }

  public function field_len($nr)
  {
    return pg_field_size($this->result, $nr);
  }

  public function fetch_row()
  {
    if (!isset($this->result) || $this->result === false) {
      $this->currentrow = false;
      $this->numrows = 0;
      return false;
    }
    $this->currentrow = pg_fetch_row($this->result);
    $this->numrows = $this->num_rows();
    return $this->currentrow;
  }

  public function fetch_object()
  {
    return pg_fetch_object($this->result);
  }

  public function fetch_array()
  {
    return pg_fetch_array($this->result);
  }

  public function free_result()
  {
    if (isset($this->result) and ($this->result != false)) {
      pg_free_result($this->result);
      unset($this->result);
      unset($this->fields);
    }
  }

  public function close()
  {
    if (isset($this->result)) {
      $this->free_result();
    }
    pg_close($this->link);
    unset($this->link);
  }

//Ende des Objectes
}
?>
