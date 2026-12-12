<?php
// Tabellen. Teil von ../bs_visual_objects.php, nur von dort eingebunden.
if (!defined('BS_VISUAL_OBJECTS')) { http_response_code(404); exit; }


/*-------------------------------------------------------------------------*/	


 //Hilfsklasse fuer bs_table, nicht zum direkten Gebrauch
 class bs_table_cell extends bs_visible
{

 public $contents=array();
 public $width;
 public $height;
 public $valign;
 public $align;
 public $overflow;
 public $nowrap;
 
 public function __construct()
 {
  parent::__construct();		
  $this->valign="top";
  $this->align="left";
  $this->overflow="auto";
  $this->nowrap="0";  //nicht aktiviert
 }	
 public function write()
 {
  if($this->nowrap=="1") $nw="nowrap";
  else $nw="";
  echo"<div  class=\"col\" > ";
  for($i=0;$i<count($this->contents);$i++)
  {
  	$this->contents[$i]->write();
  }
  echo"</div>";	
 }
 public function set_width($width)
 {
  $this->width=$width;	
 }
 
 public function set_height($height)
 {
  $this->height=$height;	
 }
  public function set_nowrap($nowrap)
 {
  $this->nowrap=$nowrap;	
 }
 public function add_content($content)
 {
  $n=count($this->contents);	 
  $this->contents[$n]=$content;	
 }	
 //------------------------------------------------------------------------------------------	
}	

//Hilfsklasse fuer bs_table, nicht zum direkten Gebrauch

class bs_table_row extends bs_visible
{

 public $cells=array();
 	
 public function __construct()
 {
  parent::__construct();		
 }	
 
 public function write()
 {
  echo"<div class=\"row gx-3\" >";
  for($i=0;$i<count($this->cells);$i++)
  {
  	$this->cells[$i]->write();
  }
  echo"</div>";	
 }
 
 public function add_cell($cell)
 {
  $n=count($this->cells);	 
  $this->cells[$n]=$cell;	
 }	
 	
 public function set_width($colnum,$width)
 {
  $this->cells[$colnum-1]->set_width($width);	
 }
 
 public function set_nowrap($colnum,$nowrap)
 {
  $this->cells[$colnum-1]->set_nowrap($nowrap);	
 }
 
 public function set_height($colnum,$height)
 {
  $this->cells[$colnum-1]->set_height($height);	
 }
 
 public function add($colnum,$content)
 {
  $this->cells[$colnum-1]->add_content($content);	
 }	
 
 //class
}		
 
//----------------------------------------------------------------------------------------	

class bs_table extends bs_visible
{
 public $width;
 public $numrows;	
 public $numcols;
 public $rows=array();
 public $valign;
 public $cellspacing;
 public $cellpadding;
 public $height;
 public $align;
 public $bgcolor;
 public $nowrap;
 public $border;
 public $typ;
 
 public function __construct($name,$numrows,$numcols,$width="100%",$typ="row")
 //public function __construct($name,$numrows,$numcols,$typ="row")
 {
  parent::__construct();		 
  $this->name=$name;	
  $this->numrows=$numrows;
  $this->numcols=$numcols;
  //$this->width=$width;
  $this->border="0";
  $this->valign="top";
  $this->align="left";
  $this->cellspacing="0";
  $this->cellpadding="0";
  $this->bgcolor="";
  $this->nowrap="0";
  $this->typ=$typ;
  //rows und cells dazufuegen
  for($i=0;$i<$numrows;$i++)
  {
  	$row=new bs_table_row();
  	for($j=0;$j<$numcols;$j++)
  	{
  	 $cell=new bs_table_cell();	
  	 $row->add_cell($cell);	
  	}
  	$this->add_row($row);
  }	
 }		
 
 public function set_width($width)
 {
  $this->width=$width;	
 }
 
 public function set_cellspacing($cellspacing)
 {
  $this->cellspacing=$cellspacing;	
 }
 
 public function set_cellpadding($cellpadding)
 {
  $this->cellpadding=$cellpadding;	
 }
 
 public function set_valign($valign)
 {
  $this->valign=$valign;	
 }
 
 
 public function set_align($align)
 {
  $this->align=$align;	
 }
 
 public function set_bgcolor($bgcolor)
 {
  $this->bgcolor=$bgcolor;	
 }
 
 public function add_row($row)
 {
  $n=count($this->rows);	 
  $this->rows[$n]=$row;	
 }
 
 public function add($rownum,$colnum,$content)
 {
  $this->rows[$rownum-1]->add($colnum,$content);
 }	
 	
 public function set_cell_width($rownum,$colnum,$width)
 {
  $this->rows[$rownum-1]->set_width($colnum,$width);
 }	
 
 public function set_cell_height($rownum,$colnum,$height)
 {
  $this->rows[$rownum-1]->set_height($colnum,$height);
 }	
 
 public function set_cell_nowrap($rownum,$colnum,$nowrap)
 {
  $this->rows[$rownum-1]->set_nowrap($colnum,$nowrap);
 }	
 	
 		
 public function write()
 {
  echo"<div class=\"$this->typ gx-1\" name=\"$this->name\"  >";

  for ($i=0;$i<count($this->rows);$i++)
  {
  	$row=$this->rows[$i];
  	$row->write();
  }	  echo"</div>";	
 }		

//-------------------------------bs_table----------------------------------------------	
}
