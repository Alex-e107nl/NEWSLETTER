<?php
/*
+ ----------------------------------------------------------------------------+
|     e107 website system - Dutch Language File.
|
|     $URL:$
|     $Revision:$
|     $Date:$
|     $Author: Yvalni, Tgtje $
+----------------------------------------------------------------------------+
*/

define("NLLAN_04", "De nieuwsbrief plugin is succesvol geïnstalleerd. Ga naar Nieuwsbrief in de pluginsectie van het beheerscherm om te configureren.");
define("NLLAN_05", "Nog geen nieuwsbrieven gedefinieerd");
define("NLLAN_07", "Abonnees");
define("NLLAN_10", "Aanwezige nieuwsbrieven");
define("NLLAN_11", "Nog geen nieuwsbrief uitgaven");
define("NLLAN_12", "Uitgave");
define("NLLAN_13", "[Ouder ID] Onderwerp/titel");
define("NLLAN_14", "Verzonden?");
define("NLLAN_17", "Niet verzonden. Klik om te versturen");
define("NLLAN_18", "Wil je deze e-mail aan alle abonnees versturen?");
define("NLLAN_19", "Wil je deze uitgave van de nieuwsbrief verwijderen?");
define("NLLAN_20", "Aanwezige uitgaven");
define("NLLAN_23", "Koptekst");
define("NLLAN_24", "Voettekst");
define("NLLAN_30", "Nieuwsbrief");
define("NLLAN_31", "Onderwerp / Titel");
define("NLLAN_32", "Uitgave nummer");
define("NLLAN_33", "Tekst");
define("NLLAN_36", "Bijwerken uitgave nieuwsbrief");
define("NLLAN_37", "Aanmaken uitgave nieuwsbrief");
define("NLLAN_39", "Nieuwsbriefuitgave opgeslagen in de database. Klik op de “Verzenden uitgave” knop in het Opties menu om de uitgave te versturen.");
define("NLLAN_40", "Verzending gereed - uitgave verzonden aan [x] abonnees ");
define("NLLAN_41", "geen abonnee(s) gevonden - email geannuleerd.");
define("NLLAN_44", "Nieuwsbrief voorpagina");
define("NLLAN_45", "Aanmaken nieuwsbrief ");
define("NLLAN_46", "Aanmaken uitgave");
define("NLLAN_47", "Nieuwsbrief opties");
//define("NLLAN_48", "Je bent geabonneerd op deze nieuwsbrief. Als je je af wilt melden, klik dan op de onderstaande knop.");
//define("NLLAN_49", "Wil je je echt afmelden voor deze nieuwsbrief?");

define("NLLAN_54", "Versturen");
define("NLLAN_56", "Nieuwsbrief ID niet aanwezig");
define("NLLAN_62", "Gebruiker is geblokkeerd! (of nog net niet volledig geregistreerd)");
define("NLLAN_63", "Totaal aantal aanmeldingen");
define("NLLAN_64", "Keer terug naar de nieuwsbrief hoofdpagina");
define("NLLAN_65", "Aanmelders overzicht nieuwsbrief ID");
define("NLLAN_66", "Je nieuwsbrief abonnee lijst werd opgeschoond.");
define("NLLAN_REFUSED_TOKEN_MISSING", "De abonnee is niet verwijderd, omdat de link geen beveiligingstoken bevatte. Gebruik de verwijderknop in de abonneelijst in plaats van een bladwijzer of een link op een andere website."); 
define("NLLAN_DELETE_REFUSED_ISSUES_REMAIN", "De nieuwsbrief is niet verwijderd, omdat er nog edities in staan. Resterende edities: [x]. Verwijder deze eerst, en daarna de nieuwsbrief.");

// v2.0 - New UI strings for modern newsletter plugin
define("NLLAN_TAB_NEWSLETTER", "Nieuwsbrieven");
define("NLLAN_TAB_RECIPIENTS", "Ontvangers");
define("NLLAN_TAB_LOG", "Verzendlogboek");

define("NLLAN_CREATE_NEW", "Nieuwe nieuwsbrief aanmaken");
define("NLLAN_EDIT_NEWSLETTER", "Nieuwsbrief bewerken");
define("NLLAN_TITLE_FIELD", "Titel / Onderwerp");
define("NLLAN_BODY_EDITOR", "Inhoud (WYSIWYG editor)");
define("NLLAN_TEMPLATE_SELECT", "E-mail template");
define("NLLAN_TRACKING_TOGGLE", "Leesstatus bijhouden");
define("NLLAN_TRACKING_HELP", "Schakel in om te zien wanneer lezers de e-mail hebben geopend (uit voor GDPR-compliance)");

define("NLLAN_RECIPIENTS_ALL_MEMBERS", "Alle leden");
define("NLLAN_RECIPIENTS_CLASS", "Specifieke gebruikersklasse(n)");
define("NLLAN_RECIPIENTS_SELECTED", "Geselecteerde leden");
define("NLLAN_RECIPIENT_COUNT", "[x] ontvanger(s)");
define("NLLAN_SEARCH_MEMBERS", "Zoek lid op naam of e-mail...");
define("NLLAN_SELECTED_MEMBERS", "Geselecteerd");

define("NLLAN_IMPORT_MANUAL", "Handmatig toevoegen");
define("NLLAN_IMPORT_CSV", "CSV-bestand importeren");
define("NLLAN_EMAIL_FIELD", "E-mailadres");
define("NLLAN_NAME_FIELD", "Naam (optioneel)");
define("NLLAN_ADD_BUTTON", "Toevoegen");

define("NLLAN_LOG_SENT", "Verzonden");
define("NLLAN_LOG_DELIVERED", "Afgeleverd");
define("NLLAN_LOG_BOUNCED", "Geweigerd");
define("NLLAN_LOG_FAILED", "Mislukt");
define("NLLAN_LOG_READ", "Gelezen");

define("NLLAN_UPGRADE_SUCCESS", "Database update voltooid!");
define("NLLAN_INSTALL_SUCCESS", "Plugin succesvol geïnstalleerd!");

// v2.0 - Send functionality
define("NLLAN_SEND_NEWSLETTER", "Nieuwsbrief versturen");
define("NLLAN_CONFIRM_SEND", "Weet je zeker dat je deze nieuwsbrief wilt versturen naar [x] ontvangers?");
define("NLLAN_SENT_SUCCESS", "Nieuwsbrief toegevoegd aan de mailwachtrij - verzonden naar [x] ontvanger(s).");
define("NLLAN_NO_RECIPIENTS", "Geen ontvangers gevonden - versturen geannuleerd.");

// v2.x - Public subscription form (front-end)
define("LAN_NL_SUBSCRIBE_TITLE", "Schrijf je in voor onze nieuwsbrief");
define("LAN_NL_SUBSCRIBE_NAME", "Naam");
define("LAN_NL_SUBSCRIBE_EMAIL", "E-mailadres");
define("LAN_NL_SUBSCRIBE_BUTTON", "Inschrijven");
define("LAN_NL_SUBSCRIBE_REQUIRED", "Vul a.u.b. alle verplichte velden in.");
define("LAN_NL_SUBSCRIBE_INVALID_EMAIL", "Vul a.u.b. een geldig e-mailadres in.");
define("LAN_NL_SUBSCRIBE_GDPR_CONSENT", "Ik ga ermee akkoord dat mijn gegevens worden opgeslagen en verwerkt voor het ontvangen van de nieuwsbrief.");
define("LAN_NL_SUBSCRIBE_GDPR_HELP", "Je kunt ons privacypolicy hier vinden: [x]");
define("LAN_NL_SUBSCRIBE_PRIVACY_POLICY", "Privacybeleid");
define("LAN_NL_SUBSCRIBE_GDPR_REQUIRED", "Je moet akkoord gaan met het privacybeleid om je in te schrijven.");
define("LAN_NL_SUBSCRIBE_SUCCESS_NEW", "Bedankt voor je inschrijving! Je ontvangt binnenkort onze nieuwsbrief.");
define("LAN_NL_SUBSCRIBE_SUCCESS_EXISTING", "Bedankt! Je bent nu ingeschreven voor onze nieuwsbrief.");
define("LAN_NL_SUBSCRIBE_ALREADY", "Je bent al ingeschreven voor onze nieuwsbrief.");
define("LAN_NL_SUBSCRIBE_ERROR", "Er is een fout opgetreden bij het verwerken van je inschrijving. Probeer het later opnieuw.");
define("LAN_NL_SUBSCRIBE_TOKEN_ERROR", "Ongeldige aanvraag. Vernieuw de pagina en probeer het opnieuw.");

// v2.x - Preferences page
define("LAN_NL_PREFERENCES_TITLE", "Voorkeuren");
define("NLLAN_PREFERENCES_TITLE", "Algemene voorkeuren");
define("NLLAN_CAPTCHA_TOGGLE", "Captcha bescherming");
define("NLLAN_CAPTCHA_HELP", "Schakel captcha in om spam te voorkomen op het openbare inschrijfformulier.");

// v2.x - Include site logo in emails
define("NLLAN_INCLUDE_LOGO_TOGGLE", "Logo toevoegen aan e-mails");
define("NLLAN_INCLUDE_LOGO_HELP", "Voeg automatisch het sitesitelogo toe bovenaan elke nieuwsbrief-e-mail (indien ingesteld in Site Informatie).");

// v2.x - Include latest news in emails
define("NLLAN_INCLUDE_NEWS_TOGGLE", "Laatste nieuwsberichten toevoegen");
define("NLLAN_INCLUDE_NEWS_HELP", "Voeg de meest recente nieuwsberichten van je website toe onderaan elke nieuwsbrief-e-mail (indien de Nieuws plugin actief is).");
define("NLLAN_NEWS_COUNT", "Aantal nieuwsberichten");
