<?php
// Text, Label, Div, Tabs und Iframe. Teil von ../bs_visual_objects.php, nur von dort eingebunden.
if (!defined('BS_VISUAL_OBJECTS')) { http_response_code(404); exit; }



//Textausgabe

class bs_text extends bs_visible
{
  public $text;
  public $link;
  public $target;
  public $pos;
  public $color;
  public $size;
  
  public function __construct($text,$link="",$target="_self",$pos="",$color="",$size="")	//text-bg-primary secondary success danger warning info light dark
  // pos text-start text-center text-end ??
  {
  	
  	parent::__construct();
  	$this->text =$text;
  	$this->link=$link;
    $this->pos=$pos;
  	$this->target=$target;
    $this->color=$color;
    $this->size=$size;
   }
   
 
   
  public function write()
  {
  	if($this->link=="")
  	{
      echo"<text class=\"$this->pos $this->color $this->size\" target=\"$this->target\" >".$this->text."</text>";
  	}
  	else 
  	{
  	 echo"<a class=\"$this->pos $this->color $this->size\" href=\"$this->link\" target=\"$this->target\" >".$this->text."</a>";	
  	}
  } 
  
}
//-----------------------------------Text mit inline Stil-----------------------
class bs_span_text extends bs_visible
{
  public $text;
  public $link;
  public $class;
    
  public function __construct($text,$class,$link="")	
  {
  	
  	parent::__construct();
  	$this->text =$text;
  	$this->link=$link;
  	if ($class=="vs_disabled_edit_green_text form-control-sm")
    {
    $this->cssclass="text-bg-danger form-control-sm";
    } else
    {$this->cssclass="text-bg-secondary form-control-sm";}
   }
   
 
   
  public function write()
  {
  	if($this->link=="")
  	{
  	 echo"<span id=\"$this->id\" style=\"$this->style\" class=\"$this->cssclass\" >$this->text</span>";	
  	}
  	else
  	{
  	 echo"<span id=\"$this->id\"  style=\"$this->style\" class=\"$this->cssclass\"><a class=\"$this->cssclass\" href=\"$this->link\" >".
  	       $this->text."</a></span>";	
  	}
  } 
  
}

//----------------------------label------------------------------------

class bs_label extends bs_visible
{
  public $text;
 
  
  public function __construct($text)	
  {
  	parent::__construct();
  	$this->text =$text;
  }
   
  public function write()
  {
   echo"<label style=\"$this->style\" class=\"rounded text-bg-primary\">" .$this->text." &nbsp;</label>";	
  } 
  
}


//***********************Bereich****************************************

class bs_div extends bs_visible
{
 public $contents=array();
 public $width;
 public $height;
 public $align;
 public $color;
 public $main_window;
 public $typ;
 public $pos;
 public $cellspacing;
 public $cellpadding;
 
 public function __construct($width="",$height="",$align="left",$color="",$name="",$id="",$typ="row",$pos="")
 {
  parent::__construct();
  if ($width<>"" and $width<13)
  {$this->width= "-".$width;}
  //else {  $this->width= $width;}
  else {  $this->width= null;}
  $this->height= $height;
  $this->align= $align;
  $this->color= $color;
  $this->name = $name;
  $this->id = $id;
  $this->typ= $typ;
  $this->pos= $pos;
  $this->main_window=0;  
 }	
 
 public function add($content)
 {
  $n=count($this->contents);	 
  $this->contents[$n]=$content;	
 }	
 	
 public function write()
 {
echo "<div name=\"$this->name\" id=\"$this->id\" class=\"$this->typ$this->width $this->pos\" >";	
  for($i=0;$i<count($this->contents);$i++)
  {
  	$this->contents[$i]->write();
  }
  echo"</div>";	
  //Falls Hauptfenster: Fenstergroesse auf div-Groesse reduzieren(expandieren)
  if($this->main_window==1)
  {
	 echo"<script language=\"javascript\" >window.innerWidth=$this->width+8; window.innerHeight= $this->height+20;</script>";
  }	
 }
 public function set_cellspacing($cellspacing)
 {
  $this->cellspacing=$cellspacing;	
 }
 public function set_cellpadding($cellpadding)
 {
  $this->cellpadding=$cellpadding;	
 }
 public function set_width($width)
 {
  $this->width=$width;	
 }
 
  public function set_main_window($main_window)
 {
  $this->main_window=$main_window;	
 }
 
}
//************************************************************

class bs_tab extends bs_visible
//Hilfsklasse fuer bs_tabs
{
 public $caption;
 public $img;
 public $target;
 public $get;
 //2026-07-09 DW: optionales Icon (lucide-static Dateiname), additiv - leer
 //lassen fuer unveraendertes Verhalten wie bisher.
 public $icon = "";


 public function __construct($name,$caption="")
 {
   parent::__construct();
   $this->name=$name;
   if ($caption=="")
   $this->caption=$this->name;
   else $this->caption=ucfirst($caption);
   $this->target=$_SERVER["PHP_SELF"];
 }

 public function set_get($get)
 {
  $this->get=$get;
 }

 public function set_icon($icon)
 {
  $this->icon=$icon;
 }

 private function icon_html()
 {
  if ($this->icon=="") return "";
  return bs_lucide_icon($this->icon, "vs_kartei_tab_icon");
 }

 public function write_active()
 {
  echo '<a class="nav-link active">'.$this->icon_html().$this->caption.'</a>';
 }

 public function write_inactive()
 {
   echo '<a class="nav-link" href='.$this->target.$this->get.'>'.$this->icon_html().$this->caption.'</a>';
 }

}


class bs_tabs extends bs_visible
{
  public $tabs=array();
  public $activetab;
  public $numtabs;
  public $width;
  public $bg_active;
  public $bg_inactive;
  
  
  public function __construct($width="100%",$bg_active="",$bg_inactive="")
  {
  	parent::__construct();
  	$numtabs=0;
  	$this->width=$width;
  	$this->activetab=1;
  	$this->bg_active=$bg_active;
  	$this->bg_inactive=$bg_inactive;
  }	
  
  public function add($tabnum,$content)
  {
   $this->tabs[$tabnum-1]->add($content);
   
  }	
  public function add_tab($caption,$get,$icon="")
  {
   $n=count($this->tabs);
   $this->tabs[$n]=new bs_tab($caption);
   $this->tabs[$n]->set_get($get);
   if ($icon!="") $this->tabs[$n]->set_icon($icon);
   $numtabs=count($this->tabs);
  }
  public function set_active_tab($activetab)
  {
  	$this->activetab=$activetab;
  }
  
  public function set_get($num,$get)
  {
   $this->tabs[$num-1]->set_get($get);
  }
  
  public function write()
  {
   $n=count($this->tabs);
   if ($n==0) return;
   echo '<ul class="nav nav-tabs justify-content-center nav-fill">';
   //Ueberschriften
   $w=round(1/$n*100);
   for($i=0;$i<$n;$i++)
   {
   	if ($i==($this->activetab-1))
  	{
     echo '<li class="nav-item">';	
  	 $this->tabs[$i]->write_active();
  	 echo"</li>";
  	}
  	else 
  	{
         echo '<li class="nav-item">';	
  	 $this->tabs[$i]->write_inactive();
  	 echo"</li>";
  	}
   }
   echo"</ul>";	
  }
}

class bs_iframe extends bs_visible
{
  public $src;
  public $width;
  public $height;
  public $align;
  public $scrolling;
 
 
  
  public function __construct($name,$src,$width,$height,$align="left",$scrolling="yes")	
  {
  	parent::__construct();
  	$this->name=$name;
  	$this->src =$src;
  	$this->width=$width;
  	$this->height=$height;
  	$this->align=$align;
  	$this->scrolling=$scrolling;
  }
   
  public function write()
  {
   echo"<iframe style=\"$this->style\" class=\"$this->cssclass\" src=\"$this->src\" name=\"$this->name\" width=\"$this->width\"" .
   		"height=\"$this->height\" align=\"$this->align\" scrolling=\"$this->scrolling\">";
   
   echo"</iframe>";
  } 
  
}
