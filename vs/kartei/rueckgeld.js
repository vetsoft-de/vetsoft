/*
 *      rueckgeld.js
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





function betrag_onkeyup()
{
	var v_zurueck;
	//erst Daten erfassen
	var v_betrag=this.document.t.betrag.value;
	v_betrag=v_betrag.replace(/,/,".");
	var v_gegeben=this.document.t.gegeben.value;
	v_gegeben=v_gegeben.replace(/,/,".");
	v_zurueck=String(v_gegeben - v_betrag);
	v_zurueck = v_zurueck.replace(/\W/,",");
	this.document.t.zurueck.value=v_zurueck;
}



