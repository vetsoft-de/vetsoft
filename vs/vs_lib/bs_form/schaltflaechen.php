<?php
// Buttons. Teil von ../bs_form_objects.php, nur von dort eingebunden.
if (!defined('BS_FORM_OBJECTS')) { http_response_code(404); exit; }

//bs classes DW Weihnachten 22
class bs_button extends bs_control
{
  public $type;
  public $disabled;
  public $label;
  public $class;
  public function __construct($type,$label,$class="btn btn-secondary btn-sm",$disabled="false") //btn btn-outline-secondary
  {
   parent::__construct();
   $this->type=$type;
   $this->label=$label;  
   $this->disabled="";
   $this->class=$class;
   //if ($disabled != "false" ) $this->disabled = "disabled=\"true\" ";   
   //disabled raus --> kam von KM 2015 wg seines js datepickers :-()
   //  if (($disabled == "true")) $this->class = $this->class.' disabled';
  }	
  public function write_control()
  {
  	echo"<button class=\"$this->class\" type=\"$this->type\" accesskey=\"$this->accesskey\"> $this->label </button>";
  }	
}

class bs_close extends bs_control
{
  public $type;
  public $disabled;
  public $class;
  public function __construct($label="Schlie&szlig;en",$disabled="false",$class="btn btn-secondary btn-sm")
  {
   parent::__construct();
   $this->type="reset";
   $this->label=$label;  
   $this->disabled="";
   $this->class=$class;
   //disabled raus --> kam von KM 2015 wg seines js datepickers :-()
   //if (($disabled == "true")) $this->class = $this->class.' disabled';
  }	
  public function write_control()
  {
  	echo"<button class=\"$this->class\" type=\"$this->type\" accesskey=\"$this->accesskey\" onclick=\"javascript:{window.close();}\"> $this->label </button>";
  }	
}


//2015-01-06 KM: disabled raus genommen
// Das Ganze funktioniert nicht, wenn etwas mit Javascript veraendert wird,
// dann bleibt der Speichern-Button gesperrt, z.B. Datepicker oder CKEditor.

class bs_submit extends bs_control
{
  public $type;
  public $auto;
  public $class;
  public $disabled;
  //2015-07-27 DW 4. Parameter auto hinzugefuegt, damit automatische Weiterleitungen funktionieren
  public function __construct($name,$label,$disabled="false",$auto="false",$class="btn btn-secondary btn-sm")
  {
   parent::__construct();
   $this->name=$name;
   $this->label=$label;
   //2015-07-27 DW: Verankerung der Eigenschaft auto zur Weiterleitung
   $this->auto=$auto;  
   $this->class=$class;
   $this->disabled="";
   //if ($disabled != "false" ) $this->disabled = "disabled"; 
   //disabled raus --> kam von KM 2015 wg seines js datepickers :-()
   //   if (($disabled == "true")) $this->class = $this->class.' disabled';
  }	
  public function write_control()
  {
  	// if wegen automatischer Weiterleitung - siehe oben --> 4. Parameter
  	// verhaelt sich, wie wenn der Button direkt gedrueckt wird
  	if ($this->auto=="true") 
  		echo "<input type=\"submit\"  class=\"$this->class\" name=\"$this->name\" value=\"$this->label\"  accesskey=\"$this->accesskey\"><script type=\"text/javascript\">
			window.onload = function() {
			document.$this->name.submit();
			}
			</script>";
	else 
		echo "<input class=\"$this->class\" type=\"submit\"  name=\"$this->name\" value=\"$this->label\"  accesskey=\"$this->accesskey\">";
  }
}


//2015-01-06 KM: disabled raus genommen
// Das Ganze funktioniert nicht, wenn etwas mit Javascript veraendert wird,

class bs_reset extends bs_control
{
  public $type;
  public $value;
  public $class;
  public $disabled;
  public function __construct($name,$value,$disabled="false",$class="btn btn-secondary btn-sm") //true und false falsch rum :-)
  {
   parent::__construct();
   $this->name=$name;
   $this->value=$value;  
   $this->class=$class;
   $this->disabled=$disabled;
   //if ($disabled != "false" ) $this->disabled = "disabled";    
   //disabled raus --> kam von KM 2015 wg seines js datepickers :-()
   //if (($disabled == "true")) $this->class = $this->class.' disabled';
  }	
  public function write_control()
  {
	//$onclick="onclick=\"javascript:{this.form.submit.disabled = true;this.form.reset.disabled = true;}\" ";
	echo "<input class=\"$this->class\" type=\"reset\" name=\"$this->name\" value=\"$this->value\" " .
			//" accesskey=\"$this->accesskey\" $onclick >";
			" accesskey=\"$this->accesskey\" >";
  }	
}


//***********************************************************************
class bs_submit_img extends bs_control
{
  public $img;
  
  public function __construct($img)
  {
   parent::__construct();
   $this->img=$img;
  }	
  public function write_control()
  {
  	echo"<input type=\"image\" src=\"$this->img\">";
  }	
	
}
