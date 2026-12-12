<?php
// Basisklasse aller Formularelemente. Teil von ../bs_form_objects.php, nur von dort eingebunden.
if (!defined('BS_FORM_OBJECTS')) { http_response_code(404); exit; }




//------------
class bs_control
//abstrakte Basisklasse
{
  public $disabled;
  public $readonly;
  public $cssclass;
  public $accesskey;
  public $label;
  public $loc;
  public $htmltext;
  public $align;
  public $valign;
  public $title;
  public $id;
  public $name;
  public $onkeyup;
  public $onchange;
  public $onkeypress;
  public $style;
  public $ondblclick;  
  public $onclick;
  
  public function __construct()
  {
   $this->disabled=" ";
   $this->readonly=" ";
   $this->accesskey="";
   $this->loc = setlocale (LC_ALL, 'de_DE@euro', 'de_DE', 'de', 'ge');
   $this->cssclass=get_class($this);
   $this->align="left";
   $this->valign="top";
   $this->title="";
   $this->label=" "; //ein Leerzeichen wegen der Ausrichtung
   $this->onkeyup="";
   $this->ondblclick="";
   $this->onclick="";   
   $this->style="";
   $this->onchange=" onChange=\"javascript:{this.form.submit.disabled = false;this.form.reset.disabled = false;} \" ";
   $this->onkeypress=" onKeyPress=\"javascript:{this.form.submit.disabled = false;this.form.reset.disabled = false;} \" ";
  }
  
  public function write_style()
  {
		if ($this->style != "")
		return " style = \"$this->style\" "; 
  }	
  
  public function add_style($style)
  {
		$this->style = $this->style.$style;
  }
  
  public function set_style($style)
  {
		$this->style = $style;
  }
  

  public function set_label_with_accesskey()
  {
   //error_log('vetsoftdebugtrick: Variable label: ' . $this->label . ' und accesskey: ' . $this->accesskey);
  	if (strpos($this->label,$this->accesskey)>-1)
  	{
  	  $s="<u>".$this->accesskey."</u>";
  	  $this->label=str_replace($this->accesskey,$s,$this->label);	 
  	}
  }	
  public function set_title($title)
  {
   $this->title=$title;
  }
  
  public function set_label($inputlabel)
  {
   $this->label=$inputlabel ;
  }
  
  public function set_css_class($inputcssclass)
  {
   $this->cssclass=$inputcssclass ;
  }
  
  public function set_disabled($disabled)
  {
   if ($disabled != "false" ) $this->disabled = "disabled=\"disabled\"";    
   else $this->disabled="";
  }
  
  public function set_readonly($readonly)
  {
   if ($readonly != "false" ) $this->readonly = " readonly=\"readonly\" ";    
   else $this->readonly="";
  }
  
  public function set_access_key($accesskey)
  {
   $this->accesskey=$accesskey;
   $this->set_label_with_accesskey();
  }
   public function set_id($id)
  {
   $this->id=$id;
  }
  
  public function write_label()
  {
   echo " "; // Ein Leerzeichen
  }
  
  public function write_control()
  {
   //Nothing to do
  }
  
  public function writeold()
  {
   if ($this->label!="")
    {
      $this->write_label();
      echo"&#160;";
    }
    $this->write_control();
    echo"&#160;&#160;";
  }


  public function write()

   {

    // wg span auch nicht mehr in Gebrauch seit Weihnachten 2022 -- Label wird aus Designgruenden nicht mehr angezeigt
    $this->write_control();

  }

} //bs_control
