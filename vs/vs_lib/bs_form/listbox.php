<?php
// Listboxen, auch aus der Datenbank. Teil von ../bs_form_objects.php, nur von dort eingebunden.
if (!defined('BS_FORM_OBJECTS')) { http_response_code(404); exit; }


//****************************************************************
class bs_listbox_item
{
 public $value;
 public $display;
 public $style;
 public function __construct($value,$display,$style="")
 {
  $this->value = $value;
  $this->display = $display;
  $this->style=$style;
 }
}

class bs_listbox extends bs_control
{
 public $name;
 public $size;
 public $width;
 public $startvalue;
 public $items=array();
 public $valuesize;
 public $displaysize;
 
 public function __construct($inputname,$inputwidth,$startvalue,$inputsize=0,$label="123",$accesskey="123")
 {
  parent::__construct();
  $this->name = $inputname;
  $this->size = $inputsize;
  $this->width = $inputwidth;
  $this->startvalue=$startvalue;
  //label hat zunächst den Namen des Controls
  $this->label = ucfirst($inputname);
  $this->valuesize=$this->width;
  $this->displaysize=$this->width;
  //Label zunächst wie der Name,falls nix sonst angegeben
  if ($label=="123")   $this->label = ucfirst($inputname);
  else $this->label=$label;
  $this->accesskey=$accesskey;
  $this->set_label_with_accesskey();
 }
 
 public function add_item($value,$display,$style="")
 {
  $c = count($this->items);
  if ($display !== null) {
              $this->items[$c]= new bs_listbox_item(substr($value,0,$this->valuesize),
                                        substr($display,0,$this->displaysize),$style);
  }
 }
 
 //setzt den Namen fuer das Label
 public function set_label($inputlabel)
 {
  $this->label = $inputlabel;
 }
 
 //setzt den Namen fuer die Laenge des Wertes
 public function set_valuesize($valuesize)
 {
  $this->valuesize = $valuesize;
 }
 
 //setzt den Namen fuer die Laenge der Anzeige
 public function set_displaysize($displaysize)
 {
  $this->displaysize = $displaysize;
 }
 
	public function write_control()
	{
    echo"<label>$this->label</label>";
		$ic=count($this->items)-1;
		if($this->startvalue=="first") $this->startvalue=$this->items[0]->value;
		if($this->startvalue=="last") $this->startvalue=$this->items[$ic]->value;
		if($this->readonly==1) $ro="readonly=\"readonly\" ";	
		echo "<select class=\"form-select-sm text-primary\" name=\"$this->name\" id=\"$this->id\" size=\"$this->size\" width=\"$this->width\" " .$this->disabled.$this->readonly.
			$this->onchange.$this->onkeypress.$this->ondblclick.$this->onclick.$this->write_style()." accesskey=\"$this->accesskey\"  >";
		for ($i=0;$i<count($this->items);$i++)
		{
			$item=$this->items[$i];
			$style = "";
			if ($item->style != "")
			$style = " style= \"".$item->style."\" ";
			if ($item->value==$this->startvalue)
			echo"<option selected value=\"$item->value\"> $item->display $style </option>";
			else
			echo"<option value=\"$item->value\"> $item->display $style </option>";
		}
		echo "</select>";
	}

	//gibt den htmltext zurueck. Verwendung z.B. fuer Ajax Requests
	public function write_to_buffer()
	{
		$buf ="";
		$ic=count($this->items)-1;
		if($this->startvalue=="first") $this->startvalue=$this->items[0]->value;
		if($this->startvalue=="last") $this->startvalue=$this->items[$ic]->value;
		if($this->readonly==1) $ro="readonly=\"readonly\" ";	
		$buf .= "<select name=\"$this->name\" id=\"$this->id\" size=\"$this->size\" width=\"$this->width\" " .$this->disabled.$this->readonly.
			$this->onchange.$this->onkeypress.$this->ondblclick.$this->onclick.$this->write_style()." accesskey=\"$this->accesskey\"  >";
		for ($i=0;$i<count($this->items);$i++)
		{
			$item=$this->items[$i];
			if ($item->value==$this->startvalue)
			$buf .= "<option selected value=\"$item->value\"> $item->display </option>";
			else
			$buf.= "<option value=\"$item->value\"> $item->display </option>";
		}
		$buf.= "</select>";
		return $buf;
	}	
 
}

//**************************************************************************

class bs_f_listbox extends bs_listbox
//liest die Items aus einer ASCII Datei
{
 public $file;
 public function __construct($inputname,$inputwidth,$inputfile,$startvalue,$inputsize=0,$label="123",$accesskey="123")
 //textdatei : 2 Felder getrennt durch ";",1.Feld Wert 2. Feld Anzeigetext
 {
  parent::__construct($inputname,$inputwidth,$startvalue,$inputsize,$label,$accesskey);
  $this->file = $inputfile;
  //Datensaetze einlesen
  if (file_exists($this->file))
  {
    $file = fopen($this->file,'r');
    if ($file)
    {
     while(!feof($file))
     {
      $row=fgets($file,80);
      $a=explode(";",$row);
      $this->add_item($a[0],$a[1]);
     }
    }
  }
 }
}

class bs_db_listbox extends bs_listbox
{
  public $displayfield;
  public $valuefield;
  public $sortfield;
  public $table;
  public $db;

  public function __construct($inputname,$inputwidth,$db,$inputtable,$inputdisplayfield,$inputvaluefield,$startvalue,
                          $inputsize=0,$label="123",$accesskey="123",$filter="",$inputsortfield="")
  {
   //DW: 2013-08-12 Bugfix Default-Werte für Label und Access-Key wg. Parse-Fehler in form-objects
   parent::__construct($inputname,$inputwidth,$startvalue,$inputsize,$label="123",$accesskey="123");
   $this->table = $inputtable;
   $this->displayfield = $inputdisplayfield;
   $this->valuefield = $inputvaluefield;
   if ($inputsortfield != "")
   $this->sortfield = $inputsortfield;
   else
   $this->sortfield = $inputdisplayfield;
   //Daten einlesen
   $this->db = $db;
  
   $sql="SELECT $this->valuefield,$this->displayfield from $this->table $filter ".
   		" order by $this->sortfield";
   $this->db->query($sql);
   while ($zeile=$this->db->fetch_row())
   {
    $value = $zeile[0]; 
    $display = $zeile[1];
    $this->add_item($value,$display);
   }
   $this->db->free_result();
   
  }
}

class bs_lb_field
{
  public $name;
  public $label;
  public $typ;
  public $len;
  public $formatstr;
  public $align;
  public $width;
  
  public function __construct()
  {
  	$this->name="";
  	$this->label="";
  	$this->typ="";
  	$this->len=-1;
  	$this->formatstr="";
  	$this->align="left";
  	$this->width=120;    //standardwert
  	$this->formatstr="";
  }
}  

class bs_db_sql_listbox extends bs_listbox
{
  public $fields;
  public $sql;
  public $startdisplayfield; //erstes  Feld, welches als Displayfeld vorgesehen ist
  public $enddisplayfield;   //letztes Feld, welches als Displayfeld vorgesehen ist 
  public $startvaluefield;   //erstes  Feld, welches als Valuefeld vorgesehen ist
  public $endvaluefield;     //letztes Feld, welches als Valuefeld vorgesehen ist 
  public $db;
  public $sepvalue;
  public $sepdisplay;
  public $target;
   
   
  public function __construct($inputname,$inputwidth,$db,$sql,$startdisplayfield,$enddisplayfield,
                              $startvaluefield,$endvaluefield,$startvalue,$inputsize=0,$label="123",$accesskey="123")
  {
   parent::__construct($inputname,$inputwidth,$startvalue,$inputsize,$label,$accesskey);
   $this->sepvalue=", ";
   $this->sepdisplay=", ";
   $this->sql = $sql;
   $this->startdisplayfield = $startdisplayfield;
   $this->enddisplayfield = $enddisplayfield;
   $this->startvaluefield = $startvaluefield;
   $this->endvaluefield = $endvaluefield;
   //2015-01-27 KM: von "_self" auf "_blank" geaendert
   $this->target="_blank";
   //Daten einlesen
   $this->db = $db;
   $this->db->query($this->sql);
   $this->get_fields(); //holt Feldinformationen
   $this->db->free_result();
   $this->load_values();
  } 
   
   public function load_values()
   {
    $this->db->query($this->sql);
  
   
   while ($zeile=$this->db->fetch_row())
   {
    $value="";
    $display="";
    for ($i=$this->startvaluefield;$i<=$this->endvaluefield ;$i++)
    {
      //-------------value korrigieren------------------
     $f_value=$zeile[$i]; 
     $typ=$this->fields[$i]->typ;
     if ($typ=="date") d_db2dis($f_value);
     if ($typ=="numeric") $f_value=ptc($f_value);
     //-------------		
     $value = $value.$f_value;
     if($i<$this->endvaluefield) $value = $value.$this->sepvalue;
    }
    for ($i=$this->startdisplayfield;$i<=$this->enddisplayfield;$i++)
    {
     //-------------Anzeigen korrigieren------------------
     //echo "<pre>", print_r ('$i' . $i. ' Zeile[$i]: ' .$zeile[$i],1), "</pre>";
     $f_display=$zeile[$i];
     $typ=$this->fields[$i]->typ;
     if ($typ=="date") d_db2dis($f_display);
     if ($typ=="numeric") $f_display=ptc($f_display);
     if ($typ=="time") t_db2dis($f_display);
     //-------------	
     $display = $display.$f_display; 
     if($i<$this->enddisplayfield) $display = $display.$this->sepdisplay;
    }
    $this->add_item($value,$display);
   }
   $this->db->free_result();
   }
  
  public function refresh_values()
  //Aufruf, nachdem Werte geaendert wurden, die bereits im Konstruktor geladen wurden(Fields, sepvalue)
  {
        //DW: geaendert wg Fehler undefined variable
        // array items einfach geleert
  	// ist eine alternative Moeglichkeit zum Loeschen des 
        // kompletten arrays: unset($this->items);
        $this->items=array();
  	$this->load_values();
  }
  
  public function get_fields()
  //nur zum internen Gebrauch 
  //wird vom Object aufgerufen
  {
   $db=$this->db;
   for ($i=0;$i<$db->num_fields();$i++)
   {
    $f1 = new bs_lb_field;
    $f1->name = $db->field_name($i);
    $f1->len = $db->field_len($i); 
    $f1->typ = $db->field_type($i);
    $f1->label = ucfirst($db->field_name($i));
    $this->fields[$i]=$f1;
   }
  }
  
  
  public function set_sepvalue($sepvalue)
  {
  	$this->sepvalue=$sepvalue;
  }
  
  public function set_sepdisplay($sepdisplay)
  {
  	$this->sepdisplay=$sepdisplay;
  }
  
   public function set_field_typ($n,$typ)
  {
    $this->fields[$n]->typ=$typ;
  }
 
 
} //---------------------end



class bs_db_sql_link_listbox extends bs_db_sql_listbox
//2015-01-23 KM: jetzt mit neuem Tab (1)
	{
	public $link;
	public $new_win;
  public $multiple;
	
	public function __construct($inputname,$inputwidth,$db,$sql,$startdisplayfield,$enddisplayfield,$startvaluefield,
											$endvaluefield,$startvalue,$link,$inputsize=0,$label="123",$accesskey="123",$multiple="multiple")
		{
		parent::__construct($inputname,$inputwidth,$db,$sql,$startdisplayfield,$enddisplayfield,
											$startvaluefield,$endvaluefield,$startvalue,$inputsize,$label,$accesskey);
		$this->link=$link;
		$this->new_win=0;
    $this->multiple=$multiple;
    //$this->style="width:auto;height:auto;";
		}
		
		
		public function set_new_win($new_win) // kein neues Fenster -> (0), neuen Tab -> (1),
		{
		$this->new_win=$new_win;
		}
		public function write_control()
		{
		if ($this->new_win == 0) // kein neuer Tab
			{
      echo "<select class=\"form-select-sm\" name=\"$this->name\" width=\"auto\" height=\"auto\" class=\"form-select\" $this->multiple " .
					"accesskey=\"$this->accesskey\" ".$this->disabled.$this->write_style().
					"onchange=\"javascript:document.location.href='$this->link' + this[this.selectedIndex].value\">";
			}

		else // neuer Tab
			{
      echo "<select class=\"form-select-sm\" name=\"$this->name\"  width=\"auto\" height=\"auto\" class=\"form-select\" $this->multiple " .
					"accesskey=\"$this->accesskey\" ".$this->disabled.$this->write_style().
					//2015-01-23 KM: von new Window auf new Tab umgestellt
					//"onchange=\"javascript:{window.open('$this->link' + this[this.selectedIndex].value,'nkk',1020,620,20,20,'no');}\">";
					"onchange=\"javascript:{window.open('$this->link' + this[this.selectedIndex].value,'nkk');}\">";
			}
		
		for ($i=0;$i<count($this->items);$i++)
			{
			$item=$this->items[$i];
			$style = "";
			if ($item->style != "")
			$style = " style= \"".$item->style."\" ";
			if ($item->value==$this->startvalue) echo"<option selected value=\"$item->value\" $style > $item->display </option>";
			else echo"<option value=\"$item->value\" $style > $item->display </option>";
			}
		echo "</select>";
		}

		public function write_to_buffer()
			{
			$buf = "";
			
			if ($this->new_win == 0) // kein neues Fenster
				{
        $buf .= "<select name=\"$this->name\"  width=\"auto\" height=\"auto\" class=\"form-select\" $this->multiple " .
					"accesskey=\"$this->accesskey\" ".$this->disabled.$this->write_style().
					"onchange=\"javascript:document.location.href='$this->link' + this[this.selectedIndex].value\">";
				}

			else // neues Fenster
				{
        $buf .= "<select name=\"$this->name\"  width=\"auto\" height=\"auto\" class=\"form-select\" $this->multiple " .
					"accesskey=\"$this->accesskey\" ".$this->disabled.$this->write_style().
					//2015-01-23 KM: von new Window auf new Tab umgestellt
					//"onchange=\"javascript:{window.open('$this->link' + this[this.selectedIndex].value,'nkk',1020,620,20,20,'no');}\">";
					"onchange=\"javascript:{window.open('$this->link' + this[this.selectedIndex].value,'nkk');}\">";
				}
			
			for ($i=0;$i<count($this->items);$i++)
				{
				$item=$this->items[$i];
				if ($item->value==$this->startvalue)
				$buf .= "<option selected value=\"$item->value\"> $item->display </option>";
				else
				$buf .= "<option value=\"$item->value\"> $item->display </option>";
				}
			$buf .= "</select>";
			return $buf;
		}
		
	}
