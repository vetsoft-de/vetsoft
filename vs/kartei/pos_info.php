<?php
/*
 *      pos_info.php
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





function preis_standard($db, $standard_id, &$faktor, &$s_bem)
	{
	//erst mal den Standard Faktor und Typ bestimmen (fuer die Leistingen)	
	$sql = "select faktor,faktor_typ,bezeichnung from vs_standard where standard_id= $1";
	$db->query_params($sql, [(string)$standard_id]);
	$row           = $db->fetch_row();
	$s_faktor      = $row[0];
	$s_faktor_typ  = $row[1];
	$s_bezeichnung = $row[2];
	$preis         = 0;
	$db->free_result();
	//1) Leistungen  	
	$mwst = ctp($dummy_A = A);
	if ($s_faktor != 0) //Standardfaktor/ -typ wird berücksichtigt
		{
		//erst mal Summe bei Faktor 1,00
		$sql = "Select sum(l.preis*p.menge) from vs_leistung l,vs_stapos p where p.typ='L' and l.leistung_id =p.position_id and p.standard_id=$1";
		$db->query_params($sql, [(string)$standard_id]);
		$row = $db->fetch_row();
		switch ($s_faktor_typ)
		{
			//auf jeden Fall
			case "i":
				$faktor = $s_faktor;
				$s_bem  = " <strong>(bei $s_bezeichnung wird immer der Faktor $s_faktor berechnet)</strong>";
				break;
			
			//nur wenn der Faktor die Obergrenze ist
			case "o":
				if ($faktor > $s_faktor)
					{
					$faktor = $s_faktor;
					$s_bem  = " <strong>(bei $s_bezeichnung ist der Faktor $s_faktor die H&ouml;chstgrenze)</strong>";
					}
				break;
			
			//nur wenn der Faktor die Untergrenze ist
			case "u":
				if ($faktor < $s_faktor)
					{
					$faktor = $s_faktor;
					$s_bem  = " <strong>(bei $s_bezeichnung ist der Faktor $s_faktor die Untergrenze)</strong>";
					}
				break;
				
		} //switch
		
		$l_sum = $row[0] * $faktor * (1 + $mwst / 100);
		$db->free_result();
		}
	
	else //Leistung_Faktor zaehlt!!!!
		{
		$sql = "select l.leistung_id,l.preis,l.faktor,l.faktor_typ, p.menge, l.bezeichnung from vs_leistung l, vs_stapos p where p.typ='L' and l.leistung_id =p.position_id and p.standard_id=$1";
		$db->query_params($sql, [(string)$standard_id]);
		while ($row = $db->fetch_row())
			{
			$leistung_faktor = $row[2];
			$l_bezeichnung   = $row[5];
			$faktor_typ      = $row[3];
			$menge           = $row[4];
			if ($leistung_faktor != 0)
				{
				switch ($faktor_typ)
				{
					//auf jeden Fall
					case "i":
						$lfaktor = $leistung_faktor;
						$s_bem .= " <br><strong>bei $l_bezeichnung wird immer der Faktor $row[2] berechnet.</strong>";
						break;
						
					//nur wenn der Faktor die Obergrenze ist
					case "o":
						if ($faktor > $leistung_faktor)
							{
							$lfaktor = $leistung_faktor;
							$s_bem .= " <br><strong> bei $l_bezeichnung ist der Faktor $row[2] die H&ouml;chstgrenze.</strong>";
							}
						else
							$lfaktor = $faktor;
						break;
						
					//nur wenn der Faktor die Untergrenze ist
					case "u":
						if ($faktor < $leistung_faktor)
							{
							$lfaktor = $leistung_faktor;
							$s_bem .= " <br><strong>bei $l_bezeichnung ist der Faktor $row[2] die Untergrenze.</strong>";
							}
						else
							$lfaktor = $faktor;
						break;
				} //switch
				} // $leistung_faktor != 0
			else
				$lfaktor = $faktor;
			$preis += $row[1] * ctp($menge) * (1 + $mwst / 100) * $lfaktor;
			} //while
		$l_sum = $preis;
		}
	//2)Medikamente  OP	
	$mwst = ctp($dummy_A = A);
	$sql  = "Select sum(m.preis*p.menge) from vs_medikament m,vs_stapos p where p.typ='M' and p.tp = '0' and m.medikament_id =p.position_id and p.standard_id=$1";
	$db->query_params($sql, [(string)$standard_id]);
	$row   = $db->fetch_row();
	$m_sum = $row[0] * (1 + $mwst / 100);
	$db->free_result();
	
	//3)Medikamente  TP	
	$mwst = ctp($dummy_A = A);
	$sql  = "Select sum(m.t_vk*p.menge) from vs_medikament m,vs_stapos p where p.typ='M' and p.tp = '1' and m.medikament_id =p.position_id and p.standard_id=$1";
	$db->query_params($sql, [(string)$standard_id]);
	$row    = $db->fetch_row();
	$mt_sum = $row[0] * (1 + $mwst / 100);
	$db->free_result();
	
	//4) Impfungen	
	$mwst = ctp($dummy_A = A);
	$sql  = "Select sum(i.preis*p.menge) from vs_impfung i,vs_stapos p where p.typ='I' and i.impfung_id =p.position_id and p.standard_id=$1";
	$db->query_params($sql, [(string)$standard_id]);
	$row   = $db->fetch_row();
	$i_sum = $row[0] * (1 + $mwst / 100);
	$db->free_result();
	
	
	//5) Futter	
	$mwst = ctp($dummy_B = B);
	$sql  = "Select sum(f.preis*p.menge) from vs_futter f,vs_stapos p where p.typ='F' and p.tp = '0' and f.futter_id =p.position_id and p.standard_id=$1";
	$db->query_params($sql, [(string)$standard_id]);
	$row   = $db->fetch_row();
	$f_sum = $row[0] * (1 + $mwst / 100);
	$db->free_result();
	
	//5.1) Futter	Teilmenge
	$mwst = ctp($dummy_B = B);
	$sql  = "Select sum(f.t_vk*p.menge) from vs_futter f,vs_stapos p where p.typ='F' and p.tp = '1' and f.futter_id =p.position_id and p.standard_id=$1";
	$db->query_params($sql, [(string)$standard_id]);
	$row   = $db->fetch_row();
	$f_sum = $row[0] * (1 + $mwst / 100);
	$db->free_result();
	
	//6) Fremdleistungen	
	$mwst = ctp($dummy_B = B);
	$sql  = "Select sum(r.preis*p.menge) from vs_fremdleistung r,vs_stapos p where p.typ='R' and r.fremdleistung_id =p.position_id and p.standard_id=$1";
	$db->query_params($sql, [(string)$standard_id]);
	$row   = $db->fetch_row();
	$r_sum = $row[0] * (1 + $mwst / 100);
	$db->free_result();
	
	//7) Verbrauchsmaterial	
	$mwst = ctp($dummy_A = A);
	$sql  = "Select sum(r.preis*p.menge) from vs_verbrauchsmaterial r,vs_stapos p where p.typ='V' and r.verbrauchsmaterial_id =p.position_id and p.standard_id=$1";
	$db->query_params($sql, [(string)$standard_id]);
	$row   = $db->fetch_row();
	$v_sum = $row[0] * (1 + $mwst / 100);
	$db->free_result();
	
	//8) Abgabewaren
	$mwst = ctp($dummy_A = A);
	$sql  = "Select sum(r.preis*p.menge) from vs_waren r,vs_stapos p where p.typ='W' and r.waren_id =p.position_id and p.standard_id=$1";
	$db->query_params($sql, [(string)$standard_id]);
	$row   = $db->fetch_row();
	$w_sum = $row[0] * (1 + $mwst / 100);
	$db->free_result();
	
	return $l_sum + $m_sum + $mt_sum + $i_sum + $f_sum + $r_sum + $v_sum + $w_sum;
	}

?>
