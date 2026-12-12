


function ctp(zahl)
{
	return zahl.replace(/,/,".");
}

function ptc(zahl)
{
	return zahl.replace(/\W/,",");
}

function kasse_summe()
{
	var e2=parseFloat(ctp(document.kasse_zeigen.e2.value));
	var e1=parseFloat(ctp(document.kasse_zeigen.e1.value));
	var c50=parseFloat(ctp(document.kasse_zeigen.c50.value));
	var c20=parseFloat(ctp(document.kasse_zeigen.c20.value));
	var c10=parseFloat(ctp(document.kasse_zeigen.c10.value));
	var c5=parseFloat(ctp(document.kasse_zeigen.c5.value));
	var c2=parseFloat(ctp(document.kasse_zeigen.c2.value));
	var c1=parseFloat(ctp(document.kasse_zeigen.c1.value));

	var e5=parseFloat(ctp(document.kasse_zeigen.e5.value));
	var e10=parseFloat(ctp(document.kasse_zeigen.e10.value));
	var e20=parseFloat(ctp(document.kasse_zeigen.e20.value));
	var e50=parseFloat(ctp(document.kasse_zeigen.e50.value));
	var e100=parseFloat(ctp(document.kasse_zeigen.e100.value));
	var e200=parseFloat(ctp(document.kasse_zeigen.e200.value));
	var summe=(c50*0.5)+(c20*0.2)+(c10*0.1)+(c5*0.05)+(c2*0.02)+(c1*0.01)+(e1*1)+(e2*2)+(e5*5)+(e10*10)+(e20*20)+(e50*50)+(e100*100)+(e200*200);
	summe=String(summe);
	document.kasse_zeigen.esumme.value=ptc(summe);
	
}

function sumtoist()
{
	document.kasse_zeigen.ist.value=document.kasse_zeigen.esumme.value;
	
}	

