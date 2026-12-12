/*
 *      scilvip_assign.js
 *
 *      Manuelle Patientenzuordnung fuer scil vIP Ergebnisse, die sich nicht
 *      automatisch ueber patient-no einem Patienten zuordnen liessen (siehe
 *      scilvip_assign_widget() in kartei/scilvip.php). Pro betroffener Datei
 *      ein eigenes Such-/Ergebnisfeld (eindeutige IDs ueber scilvip_widget_id),
 *      damit mehrere Widgets gleichzeitig auf der Seite funktionieren (z.B.
 *      nach "Alle einlesen").
 */

var scilvip_search_timer = null;

function scilvip_search_patient(input, widget_id, filename)
	{
	var resultdiv = document.getElementById("scilvip_result_" + widget_id);
	var wert = input.value;
	if (scilvip_search_timer)
		clearTimeout(scilvip_search_timer);
	if (wert.length < 2)
		{
		resultdiv.innerHTML = "";
		return;
		}
	scilvip_search_timer = setTimeout(function () { scilvip_do_search(wert, widget_id, filename); }, 250);
	}

function scilvip_do_search(wert, widget_id, filename)
	{
	var resultdiv = document.getElementById("scilvip_result_" + widget_id);
	var req = new XMLHttpRequest();
	req.open("get", "../kartei/scilvip_search_patient.php?wert=" + encodeURIComponent(wert), true);
	req.onreadystatechange = function ()
		{
		if (req.readyState != 4)
			return;
		var treffer = [];
		try { treffer = JSON.parse(req.responseText); } catch (e) { treffer = []; }
		if (treffer.length == 0)
			{
			resultdiv.innerHTML = "<div class=\"scilvip_search_empty\">Keine Treffer</div>";
			return;
			}
		var html = "";
		for (var i = 0; i < treffer.length; i++)
			{
			var t = treffer[i];
			var label = t.name + " [ID " + t.patient_id + "] (" + t.rasse + ") - Besitzer: " + t.besitzer_name + ", " + t.besitzer_vorname +
					(t.wohnort ? " (" + t.wohnort + ")" : "");
			html = html + "<div class=\"scilvip_search_hit\" onclick=\"scilvip_assign_patient('" +
					encodeURIComponent(filename) + "', " + t.patient_id + ")\">" +
					label.replace(/</g, "&lt;").replace(/>/g, "&gt;") + "</div>";
			}
		resultdiv.innerHTML = html;
		};
	req.send(null);
	}

function scilvip_assign_patient(filename, patient_id)
	{
	location.href = "scilvip_import.php?action=a_assign_patient&f_scilvip=" + filename + "&patient_id=" + patient_id;
	}
