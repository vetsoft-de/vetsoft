<?php
// Icons und Bild-Links. Teil von ../bs_visual_objects.php, nur von dort eingebunden.
if (!defined('BS_VISUAL_OBJECTS')) { http_response_code(404); exit; }

/*-------------------------------------------------------------------------*/


//*************************bs_lucide_icon********************************
//Liest ein Inline-SVG-Icon aus dem lucide-static-Paket ein und cached es.
//Icons: Lucide, ISC License, https://lucide.dev
function bs_lucide_icon($name, $cssclass = "")
{
  static $cache = array();
  if (!isset($cache[$name])) {
    $path = __DIR__ . "/../../node_modules/lucide-static/icons/" . $name;
    $cache[$name] = file_exists($path) ? file_get_contents($path) : "";
  }
  $svg = $cache[$name];
  if ($cssclass != "" && $svg != "") {
    //lucide-static-SVGs haben bereits class="lucide lucide-xxx" - ergaenzen statt duplizieren
    $svg = preg_replace('/class="([^"]*)"/', 'class="$1 ' . $cssclass . '"', $svg, 1);
  }
  return $svg;
}

//Bild mit link mit der Moeglichkeit ein Ziel mit action anzugeben
class bs_action_img extends bs_visible
{
 public $img;
 public $target;
 public $action;
 public $onclick;
 public $cssclass;

 public function __construct($name,$img,$action,$target="",$onclick="",$cssclass="img-thumbnail")
 {
  parent::__construct();	
  $this->name=$name;
  $this->img=$img;
  $this->onclick=$onclick;
  $this->cssclass=$cssclass;  
  if($target=="")  $this->target=$_SERVER["PHP_SELF"];
  else $this->target=$target;
  $this->action=$action;	
 }	
 
 public function set_target($target)
 {
  $this->target=$target;	
 }
 
 public function write()
 {
  if ($this->onclick != "") $onclick = "onclick=\"javascript:{ $this->onclick }\" ";
  else $onclick="";
  if (str_ends_with($this->img, ".svg")) {
   $svg = bs_lucide_icon(basename($this->img), $this->cssclass);
   echo "<a href=\"".$this->target."?action=".$this->action."\" title=\"".$this->title."\" ".$onclick.">".$svg."</a> ";
  } else {
   echo"<a href=\"".$this->target."?action=".$this->action."\">" . "<img src='".$this->img.
   "' class='".$this->cssclass."' title='".$this->title . "'" . $onclick ."></a> ";
  }
 }
}

/*-------------------------------------------------------------------------*/

//Bild mit link mit der Moeglichkeit beim Klicken ein js auszufuehren
class bs_click_img extends bs_visible
{
 public $img;
 public $onclick;
 public $ondblclick;
 public $onrightclick; 
 public $target;
 public $cssclass;
 
 public function __construct($name,$img,$onclick,$ondblclick="",$onrightclick="",$title="",$cssclass="img-thumbnail")
 {
	parent::__construct();	
	$this->name=$name;
	$this->img=$img;
	$this->onclick=$onclick;
	$this->ondblclick=$ondblclick;
	$this->onrightclick=$onrightclick;  
  $this->cssclass=$cssclass;  
	$this->title=$title;
 }	
 
 public function set_target($target)
 {
  $this->target=$target;	
 }
 
	public function write()
	{
		if ($this->onclick != "") $onclick = "onclick=\"javascript:{ $this->onclick }\" ";
		else $onclick="";

    if (str_ends_with($this->img, ".svg")) {
     echo "<span $onclick title=\"$this->title\" style=\"cursor:pointer\">" . bs_lucide_icon(basename($this->img), $this->cssclass) . "</span>";
    } else {
     echo"<img src= \"$this->img\" class=\"$this->cssclass\" title=\"$this->title\" $onclick >";
    }
	}
}

//----------------------------------------------------------------------------------------------

//Bild mit Link 
class bs_link_img extends bs_visible
{
 public $img;
 public $linktarget;
 public $typ;
 public $imgwidth;
 public $imgheigth;
 public $class;
 
 public function __construct($img,$linktarget,$typ="_self",$imgwidth="",$imgheigth="",$class="img-fluid img-thumbnail")
 {
  parent::__construct();	
  $this->img=$img;
  $this->linktarget=$linktarget;
  $this->typ=$typ;	//_self, _blank, _top entspricht dem HTML "target"
  $this->imgwidth=$imgwidth;
  $this->imgheigth=$imgheigth;
  $this->cssclass=$class;     
 }	
 
 public function set_linktarget($linktarget)
 {
  $this->linktarget=$linktarget;	
 }
 
 public function write()
 {
  if (str_ends_with($this->img, ".svg")) {
   $svg = bs_lucide_icon(basename($this->img), $this->cssclass);
   echo "<a class=\"col\" href=\"$this->linktarget\" target=\"$this->typ\" title=\"$this->title\" style=\"$this->style\">".$svg."</a>";
  } else {
   echo"<a class=\"col\" href=\"$this->linktarget\" target=\"$this->typ\"  title=\"$this->title\"  style=\"$this->style\" ><img src=\"$this->img\" width=\"$this->imgwidth px\"  heigth=\"$this->imgheigth px\" style=\"padding-top: 5px\" class=\"$this->cssclass\" ></a>";
  }
 }
}
//----------------------------------------------------------------------------------------------



//einfaches Bild
class bs_img extends bs_visible
{
 public $img;
 public $target;
 public $onclick;
 public $width;
 public $height;
 public $pos;
 public $cssclass;
 
 public function __construct($name,$img,$width="",$height="",$pos="",$cssclass="img-thumbnail") //pos text-start text-center text-end
 {
  parent::__construct();	
  $this->name=$name;
  $this->img=$img;
  $this->width=$width;
  $this->height=$height;
  $this->cssclass=$cssclass;  
  $this->pos=$pos;
 }	
 public function set_width($width)
 {
   $this->width=$width;
 }
 
 public function write()
 {
   if (str_ends_with($this->img, ".svg")) {
     echo "<span style=\"$this->style\" class=\"$this->pos\" title=\"$this->title\">" . bs_lucide_icon(basename($this->img), $this->cssclass) . "</span>";
   } else {
   echo"<img style=\"$this->style\" src=\"$this->img\" class=\"$this->cssclass $this->pos\" width=\"$this->width\" height=\"$this->height\" $this->onclick  title=\"$this->title\">";
   }
 }
}
//------------------------------------------------------------------------------
//  Bild zum Schliessen des Fensters
class bs_close_img extends bs_visible
{
 public $img;
 public $target;
 public $action;
 public $width;
 public $height;
 public $cssclass;
 
 public function __construct($name,$img="../img/close.gif",$width="",$height="",$cssclass="img-thumbnail")
 {
  parent::__construct();	
  $this->name=$name;
  $this->img=$img;
  $this->width=$width;
  $this->height=$height;
  $this->cssclass=$cssclass;   
 }	
 public function set_width($width)
 {
   $this->width=$width;
 }
 
 public function write()
 {
   echo"<img style=\"$this->style\" src=\"$this->img\" class=\"$this->cssclass\" width=\"$this->width\".
				height=\"$this->height\" title=\"$this->title\" onclick=\"javascript:{window.close();} \">";	
 }		
}	
/*-------------------------------------------------------------------------*/	

class bs_new_window_img extends bs_visible
/*Bild mit der Moeglichkeit ein neues Fenster zu oeffnen (popup)*/
{
 public $name;
 public $cssclass;
 public $img;
 public $url;
 public $width;
 public $height;
 public $left;
 public $top;
 public $winwidth;
 public $winheight;
 public $menubar;
 
 
 public function __construct($img,$url,$winwidth,$winheight,$left,$top,$width="",$height="",$menubar=0,$name="",$cssclass="img-thumbnail")
 {
  parent::__construct();		 
  $this->img=$img;
  $this->url=$url;
  $this->winwidth=$winwidth;
  $this->winheight=$winheight;
  $this->left=$left;
  $this->top=$top;
  $this->name=$name;
  $this->width=$width;	
  $this->height=$height;	
  $this->menubar=$menubar;
  $this->cssclass=$cssclass;     
 }	
 public function write()
 {
   if($this->menubar==1) $mb="yes";
   else $mb="no";
   $onclick = "javascript:window.open('$this->url','$this->name','width=$this->winwidth,height=$this->winheight,".
       "left=$this->left,top=$this->top, menubar=$mb')";
   if (str_ends_with($this->img, ".svg")) {
     echo "<span style=\"$this->style;cursor:pointer\" title=\"$this->title\" onclick=\"".$onclick."\">" . bs_lucide_icon(basename($this->img), $this->cssclass) . "</span>";
   } else {
   echo"<img style=\"$this->style\" class='".$this->cssclass."' src='".$this->img.
       "' width='".$this->width. "' height='".$this->height."' title='".$this->title.
       "' onclick=\"".$onclick."\"$this->name>";
   }
 }
}




//2014-10-17 KM: Design-Aenderung fuer all_tab_v2
//class bs_new_tab_img
class bs_new_tab_img extends bs_visible
/*Bild mit der Moeglichkeit ein neues Fenster zu oeffnen (TAB)*/
{
 public $name;
 public $cssclass;
 public $img;
 public $url;
 public $width;
 public $height;

 public function __construct($img,$url,$width="",$height="",$cssclass="img-thumbnail")
 {
  parent::__construct();
  $this->img=$img;
  $this->url=$url;
  $this->name="";
  $this->width=$width;
  $this->height=$height;
  $this->cssclass=$cssclass;  
 }	
 public function write()
 {
   echo"<img style=\"$this->style\" class='".$this->cssclass."' src='".$this->img.
       "' width='".$this->width. "' height='".$this->height.
       "' onclick=\"javascript:window.open('$this->url','$this->name')\">";	
 }
}



class bs_hover_new_window_img extends bs_visible
/*Bild mit der Moeglichkeit ein neues Fenster zu oeffnen (popup)*/
{
 public $name;
 public $cssclass;
 public $img;
 public $url;
 public $width;
 public $height;
 public $left;
 public $top;
 public $winwidth;
 public $winheight;
 public $menubar;
 
 
 public function __construct($img,$url,$winwidth,$winheight,$left,$top,$width="",$height="",$menubar=0,$cssclass="img-thumbnail")
 {
  parent::__construct();		 
  $this->img=$img;
  $this->url=$url;
  $this->winwidth=$winwidth;
  $this->winheight=$winheight;
  $this->left=$left;
  $this->top=$top;
  $this->name="";
  $this->width=$width;	
  $this->height=$height;	
  $this->menubar=$menubar;
  $this->cssclass=$cssclass;  
 }	
 public function write()
 {
   if($this->menubar==1) $mb="yes";
   else $mb="no";
   echo"<img style=\"$this->style\" class='".$this->cssclass."' src='".$this->img.
       "' width='".$this->width. "' height='".$this->height."' title='".$this->title.
       "' onmouseover=\"javascript:window.open('$this->url','$this->name','width=$this->winwidth,height=$this->winheight,".
       "left=$this->left,top=$this->top, menubar=$mb')\">";	
 }
}	


class bs_new_dyn_window_img extends bs_visible
/*Bild mit der Moeglichkeit ein neues Fenster zu oefnen (popup)*/
{
 public $name;
 public $cssclass;
 public $img;
 public $content;
 public $width;
 public $height;
 public $left;
 public $top;
 public $winwidth;
 public $winheight;
 public function __construct($img,$content,$winwidth,$winheight,$left,$top,$width="",$height="",$cssclass="img-thumbnail")
 {
  parent::__construct();		 
  $this->img=$img;
  $this->content=$content;
  $this->winwidth=$winwidth;
  $this->winheight=$winheight;
  $this->left=$left;
  $this->top=$top;
  $this->name="";
  $this->width=$width;	
  $this->height=$height;	
  $this->cssclass=$cssclass;   
  //Zeilenumbrueche anpassen
  //2016-02-03 DW: Korrektur fehlerhafte Ausgabe vom Content.
  //$this->content=str_replace ("\n", "<br>", $this->content);
  //$this->content=str_replace ("\r", "", $this->content);
   $this->content=htmlentities($this->content,ENT_QUOTES);
 }	
 public function write()
 {
   //fenster.resizeTo($this->winwidth,$this->winheight);
   $onclick = "javascript:{public fenster=window.open('','neu','width=$this->winwidth,height=$this->winheight,".
       "left=$this->left,top=$this->top, menubar=no');" .
       " fenster.document.open();fenster.document.write('$this->content');" .
       " fenster.document.close();}";
   if (str_ends_with($this->img, ".svg")) {
     echo "<span style=\"$this->style;cursor:pointer\" title=\"$this->title\" onclick=\"".$onclick."\">" . bs_lucide_icon(basename($this->img), $this->cssclass) . "</span>";
   } else {
   echo"<img style=\"$this->style\" class='".$this->cssclass."' src='".$this->img.
       "' width='".$this->width. "' height='".$this->height."' title='".$this->title.
       "' onclick=\"".$onclick."\"'>";
   }
 }
}

//----------------------------------------------------------------------------------------
class bs_hover_new_dyn_window_img extends bs_visible
/*Bild mit der Moeglichkeit ein neues Fenster zu oefnen (popup)*/
{
 public $name;
 public $cssclass;
 public $img;
 public $content;
 public $width;
 public $height;
 public $left;
 public $top;
 public $winwidth;
 public $winheight;
 public function __construct($img,$content,$winwidth,$winheight,$left,$top,$width="",$height="",$cssclass="img-thumbnail")
 {
  parent::__construct();		 
  $this->img=$img;
  $this->content=$content;
  $this->winwidth=$winwidth;
  $this->winheight=$winheight;
  $this->left=$left;
  $this->top=$top;
  $this->name="";
  $this->width=$width;	
  $this->height=$height;	
  $this->cssclass=$cssclass;    
  //Zeilenumbrueche anpassen
  //2016-02-03 DW: Korrektur fehlerhafte Ausgabe vom Content.
  //$this->content=str_replace ("\n", "<br>", $this->content);
  //$this->content=str_replace ("\r", "", $this->content);
   $this->content=htmlentities($this->content,ENT_QUOTES);
 }	
 public function write()
 {
   //fenster.resizeTo($this->winwidth,$this->winheight);
   echo"<img style=\"$this->style\" class='".$this->cssclass."' src='".$this->img.
       "' width='".$this->width. "' height='".$this->height."' title='".$this->title.
       "' onmouseover=\"javascript:{public fenster=window.open('','neu','width=$this->winwidth,height=$this->winheight,".
       "left=$this->left,top=$this->top, menubar=no');" .
       " fenster.document.open();fenster.document.write('$this->content');" .
       " fenster.document.close();}\"'>";	
 }
}	

//----------------------------------------------------------------------------------------

class bs_alert_img extends bs_visible
/*Bild mit der Moeglichkeit ein alert zu  oeffnen */
{
 public $name;
 public $cssclass;
 public $img;
 public $text;
 
 
 
 public function __construct($img,$text,$name="")
 {
  parent::__construct();		 
  $this->img=$img;
  $this->name=$name;
  $this->cssclass="img-thumbnail";      
  //Steuerzeichen entfernen
  $text=str_replace ("\n", " ", $text);
  $text=str_replace ("\r", " ", $text);
  $this->text=$text;
 }	
 public function write()
 {
  echo "<img style=\"$this->style\" class=\"".$this->cssclass."\" src=\"".$this->img.
       "\" onclick=\"javascript:alert('$this->text')\" title=\"$this->title\">";
 }
}	
