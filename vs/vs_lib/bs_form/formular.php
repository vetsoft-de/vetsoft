<?php
// Formular-Container. Teil von ../bs_form_objects.php, nur von dort eingebunden.
if (!defined('BS_FORM_OBJECTS')) { http_response_code(404); exit; }

//Ende bs_datepicker_edit
//Ende bs_datepicker_edit

//**************bs_card*************** */
class bs_card 
{
  public $name;
  public $numrows;
  public $background;
  public $t;
  public $pos;
  public $typ;
  public function __construct($name,$numrows,$background="text-bg-secondary bg-opacity-25",$pos="",$typ="col")
  {
   $this->name = $name;
   $this->numrows = $numrows;
   $t=new bs_div("","","","",$this->name,"","",$pos);
   $this->t=$t;
   $this->background = $background;
   $this->pos=$pos;
   $this->typ=$typ;
  }	
   //Kontrollelemente zufuegen
 public function add_control($row,$control)
 {
  if ($row>$this->numrows) $row=$this->numrows; //notfalls in die letzte Zeile 	
  //$this->t->add($row,1,$control);
  $this->t->add($control);
  //$this->t->add($row,1,new bs_text(" "));
 }
  public function write()
  {
  	echo '<div class="'.$this->typ.' card small '.$this->background.'">
    <div class="card-body">';
    $this->t->write();
    echo '</div>
    </div>';
  }
}


//*************************bs_fieldset********************************
//Gruppiert Controls in einem einheitlich neutralen, mit Icon+Legend
//versehenen <fieldset> - fuer die Themenbloecke einer Karteikarte
//(Person, Adresse & Kontakt, Zahlung, ...). Bewusst ohne farbliche
//Sonderbehandlung einzelner Bloecke - alle Themen sind gleichwertig.
class bs_fieldset
{
  public $legend;
  public $icon;
  public $numrows;
  public $t;

  public function __construct($legend, $icon_name, $numrows = 1)
  {
    $this->legend = $legend;
    $this->icon = bs_lucide_icon($icon_name, "vs_fieldset_icon");
    $this->numrows = $numrows;
    $this->t = new bs_div("", "", "", "", "", "", "");
  }

  public function add_control($row, $control)
  {
    if ($row > $this->numrows) $row = $this->numrows;
    $this->t->add($control);
  }

  public function write()
  {
    echo '<fieldset class="vs_fieldset">';
    echo '<legend class="vs_fieldset_legend">' . $this->icon . ' ' . htmlspecialchars($this->legend) . '</legend>';
    $this->t->write();
    echo '</fieldset>';
  }
}



//**********************************************************************************************************************************
class bs_form
{
 public $name;
 public $action;//nach submit
 public $targetaction; // action im Zielskript nach submit
 public $method;
 public $charset;
 public $controls=array();
 public $labelpos;
 public $numrows;
 public $cssclass;
 public $enctype;
 public $caption;
 public $submit_button;
 public $reset_button;
 public $bgcolor;

 //Konstruktor
 public function __construct($inputname,$inputmethod="POST")
 {
  $this->name = $inputname;
  $this->action = $_SERVER["PHP_SELF"];
  $this->enctype="";
  $this->method = $inputmethod;
  $this->labelpos = "left";
  $this->numrows = 1;
  $this->targetaction="";
  $this->charset=charset;
  $this->cssclass="bs_form";
  $this->caption="";
  $this->submit_button="1";
  $this->reset_button="1";
 }
 //setzt den Position fuer das Label
 public function set_label_pos($inputlabelpos)
 {
   $this->labelpos = $inputlabelpos;
 }
 //setzt die Zahl der Spalten
 public function set_num_rows($inputnumrows)
 {
   $this->numrows = $inputnumrows;
 }
 //Hintergrundfarbe aendern
 public function set_bg_color($inputbgcolor)
 {
   $this->bgcolor = $inputbgcolor;
 }
 
 
 //Zielaktion festlegen
 public function set_target_action($inputtargetaction)
 {
   $this->targetaction = $inputtargetaction;
 }
 
 //Post-Methode festlegen,z.B. fuer den Dateiupload enctype="multipart/form-data"
 public function set_enctype($enctype)
 {
  $this->enctype = $enctype;
 }
 
 //Titel
 public function set_caption($caption)
 {
  $this->caption = $caption;
 }
 
 //Kontrollelemente zufuegen
 public function add_control($control)
 {
  $n = count($this->controls);
  $this->controls[$n]=$control;
 }
 
 public function write()
 {
  
  
   
   //Controls ausgeben echo $this->caption;
   $n = count($this->controls);
     //Begin Form
   echo "<form name=\"$this->name\" enctype=\"$this->enctype\" class=\"$this->cssclass\"  action=\"$this->action\"" .
   		" accept-charset=\"$this->charset\" method=\"$this->method\" >";
   
   echo"<div align=\"top\" >";
   $z=1;
   for ($i=0;$i<$n;$i++)
   {
    if ($z>$this->numrows)
    {
     $z=1;
     echo"</div><div>";
    }
    //ausgabe der kontrolls
    $c = $this->controls[$i];
    echo"<div class= \"col\" valign=\"top\">";
    if ($this->labelpos == "left")
    {
      $c->write_label();
      echo"</div><div class= \"row\" valign=\"top\">";
      $c->write_control();
      echo"</div>";
    }
    else  //Labels oben
    {
      $c->write_label();
      echo"<div>";
      $c->write_control();
      echo"</div>";
    }  
    //ende ausgabe der kontrolls
    $z++;
   }
   //*Submit und Reset Button
   echo"<br>";echo"<br>";
   echo"<div>";
   /*Zielaktion festlegen*/
   if ($this->targetaction != "")
   {echo"<input type=\"hidden\" name=\"action\" value=\"$this->targetaction\">";}
   echo"</div>";
   echo"<td>";
   if ($this->submit_button != "0")
   echo"<button type=\"submit\" accesskey=\"o\"><u> O</u>K </button> ";
   echo"</div>";
   echo"<div>";
   if ($this->reset_button != "0")
   echo"<button type=\"reset\" accesskey=\"a\" ".
   	   "onclick=\"javascript:history.back()\"><u> A</u>bbruch </button>";
   echo"</div>";

   echo"</div>";
   
   //Ende Form
   echo "</form>";
 }
 //bs_form
}


//**********************************************************************************************************************************



class bs_form_x
{
 public $name;
 public $action;//nach submit
 public $targetaction; // action im Zielskript nach submit
 public $method;
 public $charset;
 public $controls;
 public $labelpos;
 public $numrows;
 public $cssclass;
 public $tablecss;
 public $enctype;
 public $caption;
 public $bgcolor;
 public $width;
 public $t; //interne Tabelle
 public $ok; //ok Button da?
 public $cancel;//Abbruch Button da?
 
 //Konstruktor
 public function __construct($name,$numrows,$method="POST")
 {
  $this->name = $name;
  $this->action = $_SERVER["PHP_SELF"];
  $this->enctype="";
  $this->method = $method;
  $this->labelpos = "left";
  $this->numrows = $numrows;
  $this->targetaction="";
  $this->charset=charset; 
  $this->cssclass="bs_form";
  $this->tablecss="bs_form_table";
  $this->caption="";
  $this->bgcolor="text-bg-secondary bg-opacity-25 rounded";
  //$this->numrows
  $t=new bs_div("","","","",$this->name,"","");
  
  $this->t=$t;
 }
 //setzt den Position fuer das Label
 public function set_label_pos($labelpos)
 {
   $this->labelpos = $labelpos;
 }
 
 //Hintergrundfarbe aendern
 public function set_bg_color($bgcolor)
 {
   $this->bgcolor = $bgcolor;
 }
 
  public function set_width($width)
 {
  $this->width=$width;	
 }
 
 public function set_cellspacing($cellspacing)
 {
  $this->t->set_cellspacing($cellspacing);	
 }
 
 
 public function set_cellpadding($cellpadding)
 {
  $this->t->set_cellpadding($cellpadding);	
 }
 
 //Zielaktion festlegen
 public function set_target_action($targetaction)
 {
   $this->targetaction = $targetaction;
 }
 
 //Ziel festlegen
 public function set_action($action)
 {
   $this->action = $action;
 }
 
 //Post-Methode festlegen,z.B. fuer den Dateiupload enctype="multipart/form-data"
 public function set_enctype($enctype)
 {
  $this->enctype = $enctype;
 }
 
 //Titel
 public function set_caption($caption)
 {
  $this->caption = $caption;
 }
 
 //Kontrollelemente zufuegen
 public function add_control($row,$control)
 {
  if ($row>$this->numrows) $row=$this->numrows; //notfalls in die letzte Zeile 	
  //$this->t->add($row,1,$control);
  $this->t->add($control);
  //$this->t->add($row,1,new bs_text(" "));
 }
 
 public function write()
 {
   //Begin Form
  echo "<form class=\"$this->bgcolor\" name=\"$this->name\" enctype=\"$this->enctype\" action=\"$this->action\"" .
      " method=\"$this->method\" >";
  
   if ($this->targetaction != "")
   {
    $this->t->add(new bs_hidden("action",$this->targetaction));
   }
  
   $this->t->write();
   //Ende Form
   echo "</form>";
 }
 //bs_row_form
}






//_______________________________________FilterForm----------------------------------------------
class bs_db_filter_form
{
  public $name;	
  public $cssclass;	
  public $action;
  public $method;
  public $targetaction;
  public $charset;
  public $k;
  public $o;
  public $s;
  public $img;
  public $startvalue;
  var $target;
  public function __construct($inputname,$img="search.gif",$method="POST",$action="a_browse",$startvalue="")
  {
  
   $this->name=$inputname;	
   $this->cssclass=get_class($this);	
   $this->target = $_SERVER["PHP_SELF"];
   $this->method = $method;
   $this->action=$action;
   $this->charset=charset; 
   $this->k = new bs_listbox("kriterium",30,"");	
   $this->o = new bs_listbox("operator",15,"");
   $this->o->add_item("like","enth&auml;lt");
   $this->o->add_item("=","gleich");
   $this->o->add_item(">","gr&ouml;&szlig;er");
   $this->o->add_item("<","kleiner");
   $this->o->add_item("!=","ungleich");
   $this->s = new bs_edit("wert",15,20,$startvalue); 
   $this->img=$img;
   $this->startvalue=$startvalue;
  }
  
  public function write()
  {
   echo"<form name=\"$this->name\" class=\"$this->cssclass\" method= \"$this->method\" " .
   		"action=\"$this->target\" accept-charset=\"$this->charset\">";	
   echo"<table class=\"bs_db_filter_form_table\">";
   echo"<tr>";
   echo"<td valign=\"top\">";
   $this->k->write();
   echo"</td><td valign=\"top\">";
   $this->o->write();
   echo"</td><td valign=\"top\">";
   $this->s->write();
   /*Zielaktion festlegen*/
   if ($this->action != "")
       {echo"<input type=\"hidden\" name=\"action\" value=\"$this->action\">";}
   echo"</td><td valign=\"top\">";
   echo"<input type=\"image\" src=\"search.gif\">";
   echo"</td></tr></table></form> ";
  }	
}	
