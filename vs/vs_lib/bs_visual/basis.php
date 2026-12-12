<?php
// Basisklasse und Inline-Seitenrahmen. Teil von ../bs_visual_objects.php, nur von dort eingebunden.
if (!defined('BS_VISUAL_OBJECTS')) { http_response_code(404); exit; }


class bs_visible
//abstrakte Basisklasse
{
  public $name;
  public $cssclass;
  public $title;
  public $id;
  public $style;
    
  public function add_style($style) 
  {
   $this->style.=$style; 
  } 

  public function set_style($style) 
  {
   $this->style=$style; 
  } 
  
  public function set_title($title) 
  {
   $this->title=$title; 
  } 
  
  public function __construct()
  {
   $this->cssclass=get_class($this);
   $this->title="";
   $this->style="";
  }
  
 
  public function set_css_class($cssclass)
  {
   $this->cssclass=$cssclass ;
  }
  
  public function set_name($name)
  {
   $this->name=$name;
  }
  
   public function set_id($id)
  {
   $this->id=$id;
  }
  
  public function write()
  {
  	//nothing to do
  }
  
  public function write_label()
  {
  	//nothing to do, nur um in bs_form verwendet werden zu koennen
  }
} //bs_visible

// bs_ipg_start inputgruppe

class bs_ipg_start extends bs_visible
{
  public $pos;
  public $target;
  public $padding;
 
  public function __construct($pos="end-0", $target="",$padding=1)
  {
   parent::__construct();	
   if($target=="")  $this->target=$_SERVER["PHP_SELF"];
   else $this->target=$target;
   $this->pos=$pos;
   $this->padding=$padding;
  }	
  
  public function set_target($target)
  {
   $this->target=$target;	
  }
  
  public function write()
  {
   echo"<div class=\"input-group $this->pos $this->padding col\">";	
  }		
 }	
 class bs_ipg_end extends bs_visible
{
  public $start;
  public $target;
 
  public function __construct($target="")
  {
   parent::__construct();	
   if($target=="")  $this->target=$_SERVER["PHP_SELF"];
   else $this->target=$target;
  }	
  
  public function set_target($target)
  {
   $this->target=$target;	
  }
  
  public function write()
  {
   echo"</div>";	
  }		
 }	
