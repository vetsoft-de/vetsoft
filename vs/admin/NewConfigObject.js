/*
 *      NewConfigObject.js
 *			JQuery: Button Aktionen von NewConfigObject.php
 *      
 *      Copyright (C)  2017 © Vetsoft Office Projekt <http://www.http://www.vetsoft.de/>
 *                     Dirk Walter (DW),
 *                     Klaus Munsteiner (KM), 
 *                     Markus Angeli (MA)
 *					   Eric Walter (EW)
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

//2017-03-22 V 1.0 EW
//
var KOMMAZAHL_PATTERN = '-?[0-9]+(,[0-9]+)?';
var NUMBER_PATTERN = '-?[0-9]+(\\.[0-9]+)?';
var INTEGER_PATTERN = '-?[0-9]+';
var EMAIL_PATTERN = '[^\\s@]+@[^\\s@]+\\.[^\\s@]+';

$(document).ready(function(){

	$('#var_type').on('change', function() {

		ResetValidation('#delimiter');
		ResetValidation('#allowed_values');
		ResetValidation('#var_value');
		ResetValidation('#var_default_value');

		switch ($(this).val()) {
	    case "0": // Integer
			SetValidation('#var_value', {required: true, pattern: INTEGER_PATTERN});
			SetValidation('#var_default_value', {required: true, pattern: INTEGER_PATTERN});
	        break;
    	case "1": // Kommazahl
			SetValidation('#var_value', {required: true, pattern: KOMMAZAHL_PATTERN});
			SetValidation('#var_default_value', {required: true, pattern: KOMMAZAHL_PATTERN});
    	    break;
	    case "2": // String
			SetValidation('#var_value', {required: true});
			SetValidation('#var_default_value', {required: true});
        	break;
	    case "3": // Text
			SetValidation('#var_value', {required: true});
			SetValidation('#var_default_value', {required: true});
        	break;
	    case "4": // HTML
			SetValidation('#var_value', {required: true});
			SetValidation('#var_default_value', {required: true});
        	break;
	    case "5": //Email
			SetValidation('#var_value', {required: true, pattern: EMAIL_PATTERN});
			SetValidation('#var_default_value', {required: true, pattern: EMAIL_PATTERN});
	        break;
    	case "6": // Directory
			SetValidation('#var_value', {required: true});
			SetValidation('#var_default_value', {required: true});
	        break;
    	case "7": // Pfad
			SetValidation('#var_value', {required: true});
			SetValidation('#var_default_value', {required: true});
        	break;
    	case "8": // Boolean
			SetValidation('#delimiter', {required: true});
			SetValidation('#allowed_values', {required: true});
			SetValidation('#var_value', {required: true, maxLength: 1});
			SetValidation('#var_default_value', {required: true, maxLength: 1});
	        break;
    	case "9": // Floatingpoint
			SetValidation('#var_value', {required: true, pattern: NUMBER_PATTERN});
			SetValidation('#var_default_value', {required: true, pattern: NUMBER_PATTERN});
	        break;
		}
	})


	$("[id^=new]").click(function (e) {
       	e.preventDefault();

		var myform = document.getElementById('NewConfigObjectform');
		var action=$(myform).attr("action");
		var params = $(myform).serialize()+"&vs_action=new";
		var msg = "#messages";

		if (myform.checkValidity()) {
			jQuery.post (
				action,
				params,
				function(data) {
					$(msg).empty().append(data).show('1000');
					setTimeout(function() {$(msg).hide('slow');
					}, 8000);
				}
			)
		} else {
			myform.reportValidity();
			$('#messages').html("FEHLER validate");
		}
	});
});

//**********************************************************
// SetValidation / ResetValidation
//		Setzen bzw. Entfernen nativer HTML5-Validierung
//		(required/pattern/maxLength). Nutzt setCustomValidity,
//		damit pattern-Prüfung auch auf <textarea> funktioniert,
//		wo das native pattern-Attribut nicht unterstützt wird.
//**********************************************************
function SetValidation (selector, opts) {
	var el = document.querySelector(selector);
	if (!el) return;

	el.required = !!opts.required;
	el._validationPattern = opts.pattern ? new RegExp('^(' + opts.pattern + ')$') : null;
	el._validationMaxLength = opts.maxLength || null;

	if (!el._validationBound) {
		el.addEventListener('input', function () { applyCustomValidity(el); });
		el._validationBound = true;
	}
	applyCustomValidity(el);
}

function ResetValidation (selector) {
	var el = document.querySelector(selector);
	if (!el) return;
	el.required = false;
	el._validationPattern = null;
	el._validationMaxLength = null;
	el.setCustomValidity('');
}

function applyCustomValidity (el) {
	var value = el.value;
	if (el._validationPattern && value && !el._validationPattern.test(value)) {
		el.setCustomValidity('Ungültiges Format');
	} else if (el._validationMaxLength && value.length > el._validationMaxLength) {
		el.setCustomValidity('Zu lang');
	} else {
		el.setCustomValidity('');
	}
}