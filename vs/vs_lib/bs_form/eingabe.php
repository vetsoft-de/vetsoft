<?php
// Eingabefelder, Memos, Checkbox und Radio. Teil von ../bs_form_objects.php, nur von dort eingebunden.
if (!defined('BS_FORM_OBJECTS')) { http_response_code(404); exit; }




//************************bs_hidden**********************************
class bs_hidden extends bs_control
{
 public $name;
 public $value;
 public function __construct($inputname,$inputvalue="")
 {
  parent::__construct();
  $this->name = $inputname;
  $this->value = $inputvalue;
 } 
  public function write()
  {
   echo"<input type=\"hidden\" name=\"$this->name\"value=\"$this->value\">";
  }
  public function write_control()
  {
   echo"<input type=\"hidden\" name=\"$this->name\"value=\"$this->value\">";
  }
  
}



//*************************bs_datepicker********************************


//2015-01-04 KM: Neue Klasse fuer den Datepicker

class bs_datepicker extends bs_control
//Klasse fuer die Einbindung des Datepickers
{
	//Konstruktor
  public $type;
  public $value;
  public $class;
  public $size;
	public function __construct($inputname,$inputvalue,$set_id="bs_datepicker",$label="123",$accesskey="123",$class="",$size="")
	{
		parent::__construct();
		$this->type = "text";
		$this->name = $inputname;
		$this->value = $inputvalue;
		$this->id = $set_id;
		if ($label=="123")   $this->label = ucfirst($inputname);
		else $this->label=$label;
		$this->accesskey=$accesskey;
		$this->set_label_with_accesskey();
    $this->class=$class;
    $this->size=$size;
	}
	public function write_control()
	{

    if ($this->class=="form-floating") {
      echo '<div class="form-floating">'; // hier Größe möglich speziell bei "normalen" Text-Inputs über w-25, w-50, w-75
      if (str_starts_with($this->size,'w-')) {$this->class=$this->size.' form-control-sm';} else {$this->class='form-control-sm';}
      echo '<input type="'.$this->type.'" class="'.$this->class.'" id="'.$this->id.'" width="'.$this->size.'px" value="'
      .$this->value.'" name="'.$this->name.'">';
      echo '<label class="'.$this->class.' text-bg-light" for="'.$this->id.'">'.$this->label.'</label></div>';
      } else {
    echo '<span class="small w-auto rounded text-start" id="_id'.$this->name.'">'.$this->label.'</span>';
	echo"<input class=\"small w-auto rounded text-start\" type=\"$this->type\" id=\"$this->id\" name=\"$this->name\" size=\"6\" value=\"$this->value\" placeholder=\"dd.mm.yyyy\" > ";
              }
  }

	public function write_label()
	{
		$lname="label_".$this->name;	
		echo"<label name=\"$lname\">$this->label</label>";
	}
}


//*************************bs_edit********************************

class bs_edit extends bs_control
{
  public $type;
  public $name;
  public $size;
  public $length;
  public $value;
  public $label;
  public $accesskey;
  public $class;
  public $pos;
  public $placeholder;
  public $maxlength;
  public $spanclass;
   //Konstruktor
  public function __construct($inputname,$inputsize=30,$inputmaxlength=30,$inputvalue="",$label="123",$accesskey="123",$type="text",$class="small",$pos="text-start")
  {
   parent::__construct();
   $this->pos  = $pos;
   $this->type = $type;
   $this->name = $inputname;
   $this->size = $inputsize; 
   $this->maxlength = $inputmaxlength; 
   if ($inputvalue!=""){$inputvalue=htmlentities($inputvalue);}
   $this->value = $inputvalue;
   if ($type=="date") {$placeholder="dd.mm.jjjj";} else {$placeholder="Bitte tippe hier";}
   $this->placeholder = $placeholder;
   if ($label=="123")   $this->label = ucfirst($inputname);
   else $this->label=$label;
   $this->accesskey=$accesskey;
   
   if ($class=="input-group") {$this->spanclass=$class.'-text';$this->class=$class;} else {$this->spanclass=$class;$this->class=$class;}
   $this->set_label_with_accesskey();
   
  }  

  public function write_control()
  {
    if ($this->class=="form-floating") {
    echo '<div class="form-floating">'; // hier Größe möglich speziell bei "normalen" Text-Inputs über w-25, w-50, w-75
    if (str_starts_with($this->size,'w-')) {$this->class=$this->size.' form-control';} else {$this->class='form-control';}
    // maxlength fehlte hier bisher (im Gegensatz zum else-Zweig unten) -
    // jedes form-floating-bs_edit-Feld liess sich client-seitig beliebig
    // lang eintippen, unabhaengig vom uebergebenen $inputmaxlength; die
    // DB lehnte zu lange Werte dann erst beim Speichern mit einer rohen
    // Postgres-Fehlermeldung ab (Kundenmeldung 2026-08-14, Feld "Farbe").
    echo '<input type="'.$this->type.'" class="'.$this->class.' text-bg-light" id="_id'.$this->name.'" width="'.$this->size.'px" value="'
    .$this->value.'" name="'.$this->name.'" maxlength="'.$this->maxlength.'">';
    echo '<label class="text-dark" for="_id'.$this->name.'">'.$this->label.'</label></div>';
    }
    else {
  if ($this->class=="input-group") {echo '<div class="input-group '.$this->pos.'">';}
    echo '<span class="'.$this->spanclass.' w-auto rounded '.$this->pos.'" id="_id'.$this->name.'"> &nbsp;'.$this->label.' &nbsp;</span>';
    
    echo '<input type="'.$this->type.'" class="gx-3 '.$this->class.' w-auto rounded '.$this->pos.'" name="'.$this->name.
    '" value="'.$this->value.'" onchange.onKeyPress.'.$this->onkeyup.' accesskey="' .$this->accesskey. '" ' .$this->disabled.
    '" ' .$this->readonly.' size="'.$this->size.'" maxlength="'.$this->maxlength.'" placeholder="'.
    $this->placeholder.'" aria-label="'.$this->name.'" aria-describedby="_id'.$this->name.'">';
    }
  }
//bs_edit
}

class bs_i_edit extends bs_edit
//akzeptiert ganze Zahlen
{
  public function write_control()
  {	
   //Benachrichtigung für reset/submit v o r  der Validierung!!!
       if ($this->class=="input-group") {echo '<div class="input-group '.$this->pos.'">';}
       echo '<span class="'.$this->spanclass.' w-auto rounded '.$this->pos.'" id="_id'.$this->name.'"> &nbsp;'.$this->label.' &nbsp;</span>';
       
       echo '<input type="'.$this->type.'" class="gx-3 '.$this->class.' w-auto rounded '.$this->pos.'" name="'.$this->name.
       '" value="'.$this->value.'" onchange.onKeyPress.'.$this->onkeyup.' accesskey="' .$this->accesskey. '" ' .$this->disabled.
       '" ' .$this->readonly.' size="'.$this->size.'" maxlength="'.$this->maxlength.'" placeholder="'.
       $this->placeholder.'" aria-label="'.$this->name.'" aria-describedby="_id'.$this->name.'" '.onchange.
       ' onblur="javascript:return checkinteger(this.form.'.$this->name.')" ' .$this->onkeyup.
   		' onKeyPress="javascript:{this.form.submit.disabled = false;this.form.reset.disabled = false;return numbersonly(this, event);}">';
       }
  }



class bs_d_edit extends bs_edit

//akzeptiert Dezimalzahlen
{
  public function write_control()
  {
   //Benachrichtigung für reset/submit v o r  der Validierung!!!
   if ($this->label!=""){$this->label=$this->label;}	
   if ($this->class=="form-floating") {
    echo '<div class="form-floating">'; // hier Größe möglich speziell bei "normalen" Text-Inputs über w-25, w-50, w-75
    if (str_starts_with($this->size,'w-')) {$this->class=$this->size.' form-control-sm';} else {$this->class='form-control-sm';}
    echo '<input type="'.$this->type.'" class="'.$this->class.'" id="_id'.$this->name.'" width="'.$this->size.'px" value="'
    .$this->value.'" name="'.$this->name.'">';
    echo '<label class="'.$this->class.' text-bg-light" for="_id'.$this->name.'">&nbsp;'.$this->label.'&nbsp;</label></div>';
    }
    else {
   echo '<span class="small rounded" id="_id'.$this->name.'">&nbsp;'.$this->label.'&nbsp;</span>';
   echo"<input type=\"$this->type\" name=\"$this->name\" value=\"$this->value\" " .$this->disabled.$this->readonly.
       " size=\"$this->size\" maxlength=\"$this->maxlength\" class=\"small rounded\" ".
   		" accesskey=\"$this->accesskey\"".
   		" onblur=\"javascript:return checkdecimal(this.form.".$this->name.")\" " .$this->onkeyup.
   		" onKeyPress=\"javascript:{this.form.submit.disabled = false;this.form.reset.disabled = false;" .
   		" return decimalsonly(this, event);}\">";
  }
}
}
//****************************************************************************************************

//2015-02-28 KM: bs_date_edit wieder eingebaut, wird vereinzelt noch gebraucht. -- NEU fuer Datumsfelder: bs_datepicker

class bs_date_edit extends bs_edit
//verwendet den Calendar 
{
 public function write_control()
  {
    echo"<input type=\"$this->type\" name=\"$this->name\" value=\"$this->value\" " .
   		"size=\"$this->size\" maxlength=\"$this->maxlength\" class=\"$this->cssclass\" ".
		" onblur=\"javascript:return checkdate(this.form.".$this->name.")\" " .$this->onkeyup.
   		" onKeyPress=\"javascript:{this.form.submit.disabled = false;this.form.reset.disabled = false;" .
   		" return numbersandpointsonly(this, event);}\">";
  }
//bs_date_edit
}


//****************************************************************************************************
class bs_file_edit extends bs_edit
//fuer Dateien

{
  public function __construct($name,$size=30,$maxlength=30,$value="",$label="123",$accesskey="123")
  {
  	parent::__construct($name,$size,$maxlength,$value,$label,$accesskey);
  	$this->htmltext="input name=\"$this->name\" type=\"file\"  value=\"$this->value\" " .
   		             "size=\"$this->size\" maxlength=\"$this->maxlength\" " .
   	                 "class=\"$this->cssclass\" accesskey=\"$this->accesskey\" ".onchange.onKeyPress.$this->readonly.$this->disabled;
  }
  
  public function write_control()
  {
    echo"<$this->htmltext >";
    echo"<input type=\"hidden\" name=\"MAX_FILE_SIZE\" value=\"maxfilesize\">";
  }
}
//++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++


class bs_img_edit extends bs_edit
{
 public $imgwidth;
 public $fedit;
 public $tableclass;
 public $path; 
 
 public function __construct($name,$size=30,$maxlength=30,$width="50",$path="",$value="")
 {
  parent::__construct($name,$size,$maxlength,$value);	
  //Bild nur wenn eine Datei auf dem Server  ist
  if (file_exists($path.$value)) $this->imgwidth=$width ;
  else $this->imgwidth=0;
  $this->fedit="file_".$name; //
  $this->tableclass="bs_img_table";
  $this->path=$path;
 }
 
 public function write_control()
 {
   //1. sichtbares Fileedit, nur zum Laden der Bilddatei	
   echo"<table class= \"$this->tableclass\"  align=\"left\"><tr valign=\"top\"><td>";	
   echo"<input name=\"$this->fedit\" type=\"file\" ".onchange.onKeyPress.$this->disabled.$this->readonly.
       "size=\"$this->size\" maxlength=\"$this->maxlength\" " .
       "class=\"$this->cssclass\" accesskey=\"$this->accesskey\">";
   //2. Zwei unsichtbare bs_hidden, tragen den Namen der Bilddatei und MAX_FILE_SIZE
   echo"</td><input type=\"hidden\" name=\"$this->name\"value=\"$this->value\"> " ;
   echo"<input type=\"hidden\" name=\"MAX_FILE_SIZE\" value=\"maxfilesize\"><td> ";
   //3. Das Bild selber
   echo"<img src=\"".$this->path.$this->value."\" width=\"$this->imgwidth\">";
   echo"</td></tr></table>";	
 }
 //bs_img_edit  
}



//****************************************************************************************************

class bs_memo extends bs_control
{
  public $typ;
  public $name;
  public $cols;
  public $rows;
  public $value;
   
  
  public function __construct($inputname,$inputcols=30,$inputrows=6,$inputvalue="",$label="123",$accesskey="123")
  {
   parent::__construct();
   $this->name = $inputname;
   $this->cols = $inputcols; 
   $this->rows = $inputrows; 
   $this->value = $inputvalue;
   //Label zunächst wie der Name,falls nix sonst angegeben
   if ($label=="123")   $this->label = ucfirst($inputname);
   else $this->label=$label;
   $this->accesskey=$accesskey;
   $this->set_label_with_accesskey();
  }  
  //gibt den http Text aus
  public function write_control()
  {
    echo '<span class="input-group-text" id="_id'.$this->name.'">'.$this->label.':</span>';
    echo '<div class="mb-1">';
  	echo "<textarea class=\"form-control my-2\" name=\"$this->name\" cols=\"$this->cols\" rows=\"$this->rows\"" .$this->disabled.$this->readonly.
   		  "onchange.onKeyPress accesskey=\"$this->accesskey\" valign=\"top\">$this->value</textarea>";
    echo '</div>';
  }
}

//***********************************************************************************************************************************
class bs_tmce_memo extends bs_memo
{
  //DW: 2013-10-28 Redesign: class bs_tmce_memo ueberarbeitet
  // hinzugefuegte und geloeschte Zeilen ueber git dokumentiert
  // wird nicht mehr gebraucht?? -- var $tmce_typ;  //tmce typ (zusaetzliche Typen sind definierbar, muessen in einem Skripte, z.B. config....definiert sein)	
                  //in bs_form_objects sind definiert: tmce_standard, 
  public $tmce_path;      //Pfad zur tinyMCE Bibliothek
  public $height;
  public $width;
  public $typ; // text ,full,mini

  public function __construct($path,$id,$inputname,$inputcols=30,$inputrows=6,$inputvalue="",$typ="",$label="123",$accesskey="123",$height="150px")
  {
   parent::__construct($inputname,$inputcols,$inputrows,$inputvalue,$label,$accesskey);
   $this->tmce_path = $path;
   $this->cssclass="bs_tmce_memo";
   $this->id=$id;
   $this->height= $height;
   $this->width="";
   $this->typ=$typ;
  }  
  public function set_height($height)
     {
        $this->height=$height;
     }

   public function set_typ($typ)
     {
        $this->typ=$typ;
     }

   public function set_width($width)
     {
        $this->width=$width;
     }

 
  public function write_control()  
  {
      //DW: $buf nicht definiert, hier nachgeholt:
      $buf ="";
      $width="";
      $height="";
      $tmce_config_file = $this->tmce_path."/js/tinymce/tinymce.min.js";
      if ($this->height != "") $height="height:$this->height;";
      if ($this->width != "") $width="width:$this->width;";
      echo "<script type=\"text/javascript\" src=\"$tmce_config_file\"></script>";
      echo "<textarea id=\"$this->id\" name=\"$this->name\" class=\"$this->cssclass\" cols=\"$this->cols\" rows=\"$this->rows\" style=\" $height $width \" " .$this->disabled.$this->readonly.onchange.onKeyPress." accesskey=\"$this->accesskey\" >$this->value</textarea>";
      switch ($this->typ)
                {
                        case "full" :
                        break;
                        case "mini" :
                        break;
                        default:
                 //DW: 2013-10-28 java-init aus tinymce-Doku
                 // http://www.tinymce.com/tryit/basic.php +
                 // http://www.tinymce.com/wiki.php/api4:event.tinymce.Editor.change
                 $buf .="<script type=\"text/javascript\">" .
                     "tinymce.init({" .
                        "selector: \"textarea\"," .
                        "plugins: [" .
                           "\"advlist autolink lists link image charmap print preview anchor\"," .
                           "\"searchreplace visualblocks code fullscreen\"," .
                           "\"insertdatetime media table contextmenu paste\"" .
                        "]," .
                        "language : 'de'," .
                        "toolbar: \"insertfile undo redo | styleselect | bold italic | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image\"," .
                        "setup: function(editor) {" .
                                "editor.on('change', function(e) {" .
                                    //"console.log('change event dirk', e);" .
                                    // http://de.selfhtml.org/javascript/objekte/forms.htm
                                    // original: "this.form.submit.disabled = false;this.form.reset.disabled = false;" .
                                    // so geht es nicht wegen Zeichenkodierung, nur wie unten: "document.forms["mustertext_zeigen"].submit.disabled = false;document.forms["mustertext_zeigen"].reset.disabled = false;" .
                                    "document.forms[0].submit.disabled = false;document.forms[0].reset.disabled = false;" .
                                "});" .
                        "}" .
                        /* 3er API - veraltet: "setup: function(ed) {" .
                                "ed.onChange.add(function(ed, l) {" .
                                    "console.debug('Editor contents was modified. Contents: ' + l.content);" .
                                "});" .
                        "}" .
"}); </script>"; 
//*/
                        "}); </script>";
                        break;
                }
                echo $buf;
  }
  
  function write_label()
  {
   echo"<label>$this->label</label>";
  }
}


//***********************************************************************************************************************************

class bs_checkbox extends bs_control
{
  public $name;
  public $value;
  public $checked;
  
  public function __construct($name,$value,$label="")
  {
   parent::__construct();
   $this->name = $name;
   $this->value = "1";
   //Label zunaechst wie der Name,falls nicht angegeben
   if ($label=="")
   $this->label = ucfirst($name);
   else   
   $this->label = $label;
   
   if ($value=="1")
   {
   	$this->checked="checked";
   }
   else $this->checked = "";
  }  
  
  
  //gibt den http Text aus
  public function write_control()
  {
    //style raus: style=\"vertical-align:bottom;\"
   echo"<label class=\"form-check-label\" for=\"_id".$this->name."\">  ".$this->label."</label><input class=\"form-check-input\" type=\"checkbox\"  name=\"$this->name\" id=\"_id".$this->name."\" value=\"$this->value\" " .
   "onchange".$this->disabled.$this->readonly.
   "onKeyPress.". $this->checked ."  accesskey=\"$this->accesskey\"> ";
  }
}
//***********************************************************************************************************************************
class bs_radio_item extends bs_control
//kann auch als Hilfsklasse zu bs_radio verwendet werden
{
 public $name;
 public $value;
 public $checked;
 //Konstruktor
 public function __construct($inputname,$inputvalue,$inputlabel,$inputchecked="")
 {
  parent::__construct();
  $this->name = $inputname;
  $this->value =$inputvalue;
  $this->checked = $inputchecked;
  $this->label = $inputlabel;
 }
 public function write_control()
 {
  echo"<input type=\"radio\" name=\"$this->name\" value=\"$this->value\"" .$this->disabled.$this->readonly.
  		onchange.onKeyPress." $this->checked accesskey=\"$this->accesskey\"> $this->label ";
 }
  public function write_label()
  {
   // tut in diesem Fall nix,label wird per write ausgegeben 
  }
  //bs_radio_item
}

//*****************************************************************************************************************************
class bs_radio extends bs_control
//wie bs_radio_item, nur mit Umrandung, gruppiert bs_radio_items
{
  public $name;
  public $items;
  public $pos;
 
  
  //Konstruktor
  public function __construct($inputname,$inputlabel,$inputpos="h")
  {
   parent::__construct();
   $this->name = $inputname;
   //Label zunächst wie der Name
   $this->label = ucfirst($inputlabel);
   $this->pos = $inputpos;
   // DW: zugefuegt wg: count(): Parameter must be an array or an object that implements Countable in... warning ab php 7.2, error in 8
   $this->items=array();
  }  
  //setzt den Namen für das Label
  public function set_label($inputlabel)
  {
   $this->label = $inputlabel;
  }
  public function add_item($inputvalue,$inputlabel,$inputchecked="")
  {
   $n = count($this->items);
   $item = new bs_radio_item($this->name,$inputvalue,$inputlabel,$inputchecked);
   $this->items[$n] = $item;
  }
  //gibt den http Text aus
  public function write_control()
  {
   echo "<fieldset> <legend> $this->label </legend>";
   $n = count($this->items);
   for ($i=0;$i<$n;$i++)
   {
    $item = $this->items[$i];
    $item->write_control();
    //horizontal oder vertikal anordnen
    if ($this->pos != "h") echo "<br>"; 
    
   }
   echo "</fieldset>";
  }
  public function write_label()
  {
   // tut in diesem Fall nix,label wird per write ausgegeben 
  }
//bs_radio  
}
