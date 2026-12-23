<?php
/*
+ ----------------------------------------------------------------------------+
|     e107 website system - French Language File.
|
|     $URL:$
|     $Revision:$
|     $Date:$
|     $Author: Alex-e107nl / e107.nl $
+----------------------------------------------------------------------------+
*/

define("NLLAN_04", "Le plugin newsletter a été installé avec succès. Allez dans Newsletter, dans la section des plugins du panneau d'administration, pour le configurer.");
define("NLLAN_05", "Aucune newsletter définie pour le moment");
define("NLLAN_07", "Abonnés");
define("NLLAN_10", "Newsletters présentes");
define("NLLAN_11", "Aucun numéro de newsletter");
define("NLLAN_12", "Numéro");
define("NLLAN_13", "[ID parent] Sujet/titre");
define("NLLAN_14", "Envoyé ?");
define("NLLAN_17", "Non envoyé. Cliquez pour envoyer");
define("NLLAN_18", "Voulez-vous envoyer cet e-mail à tous les abonnés ?");
define("NLLAN_19", "Voulez-vous supprimer ce numéro de la newsletter ?");
define("NLLAN_20", "Numéros présents");
define("NLLAN_23", "En-tête");
define("NLLAN_24", "Pied de page");
define("NLLAN_30", "Newsletter");
define("NLLAN_31", "Sujet / Titre");
define("NLLAN_32", "Numéro d'édition");
define("NLLAN_33", "Texte");
define("NLLAN_36", "Mettre à jour le numéro de la newsletter");
define("NLLAN_37", "Créer un numéro de newsletter");
define("NLLAN_39", "Numéro de newsletter enregistré dans la base de données. Cliquez sur le bouton « Envoyer le numéro » du menu Options pour l'envoyer.");
define("NLLAN_40", "Envoi terminé - numéro envoyé à [x] abonné(s)");
define("NLLAN_41", "aucun abonné trouvé - e-mail annulé.");
define("NLLAN_44", "Page principale de la newsletter");
define("NLLAN_45", "Créer une newsletter");
define("NLLAN_46", "Créer un numéro");
define("NLLAN_47", "Options de la newsletter");
//define("NLLAN_48", "Vous êtes abonné à cette newsletter. Pour vous désabonner, cliquez sur le bouton ci-dessous.");
//define("NLLAN_49", "Voulez-vous vraiment vous désabonner de cette newsletter ?");

define("NLLAN_54", "Envoyer");
define("NLLAN_56", "ID de newsletter absent");
define("NLLAN_62", "Utilisateur bloqué ! (ou inscription pas tout à fait terminée)");
define("NLLAN_63", "Nombre total d'inscriptions");
define("NLLAN_64", "Retour à la page principale de la newsletter");
define("NLLAN_65", "Vue d'ensemble des inscrits - ID de newsletter");
define("NLLAN_66", "Votre liste d'abonnés à la newsletter a été nettoyée.");
define("NLLAN_REFUSED_TOKEN_MISSING", "L'abonné n'a pas été supprimé car le lien ne contenait aucun jeton de sécurité. Utilisez le bouton de suppression dans la liste des abonnés plutôt qu'un favori ou un lien provenant d'un autre site web.");
define("NLLAN_DELETE_REFUSED_ISSUES_REMAIN", "La newsletter n'a pas été supprimée car elle contient encore des éditions. Éditions restantes : [x]. Supprimez-les d'abord, puis la newsletter.");

// v2.0 - New UI strings for modern newsletter plugin
define("NLLAN_TAB_NEWSLETTER", "Newsletters");
define("NLLAN_TAB_RECIPIENTS", "Abonnés");
define("NLLAN_TAB_LOG", "Journal d'envoi");

define("NLLAN_CREATE_NEW", "Créer une nouvelle newsletter");
define("NLLAN_EDIT_NEWSLETTER", "Modifier la newsletter");
define("NLLAN_TITLE_FIELD", "Titre / Sujet");
define("NLLAN_BODY_EDITOR", "Contenu (éditeur WYSIWYG)");
define("NLLAN_TEMPLATE_SELECT", "Modèle d'e-mail");
define("NLLAN_TRACKING_TOGGLE", "Suivre le statut de lecture");
define("NLLAN_TRACKING_HELP", "Activez pour voir quand les lecteurs ont ouvert l'e-mail (désactivé par défaut pour la conformité RGPD)");

define("NLLAN_RECIPIENTS_ALL_MEMBERS", "Tous les membres");
define("NLLAN_RECIPIENTS_CLASS", "Classe(s) d'utilisateurs spécifique(s)");
define("NLLAN_RECIPIENTS_SELECTED", "Membres sélectionnés");
define("NLLAN_RECIPIENTS_OF", "Destinataires de « [x] »");
define("NLLAN_RECIPIENTS_TOTAL", "Total des destinataires : [x]");
define("NLLAN_BACK_TO_NEWSLETTERS", "Retour à la liste des newsletters");
// v2.23 - Envoi par lots (page de progression)
define("NLLAN_NL_SENDING_OF", "Envoi : « [x] »");
define("NLLAN_NL_SEND_KEEP_OPEN", "Veuillez laisser cette page ouverte jusqu'à la fin de l'envoi.");
define("NLLAN_NL_SEND_PROGRESS", "Envoyés : [x] &nbsp;|&nbsp; Échecs : [y] &nbsp;|&nbsp; Total : [z]");
define("NLLAN_NL_SEND_STOP", "Arrêter l'envoi");
define("NLLAN_NL_SEND_STOPPED", "L'envoi a été arrêté.");
define("NLLAN_NL_SEND_DONE", "Envoi terminé !");
define("NLLAN_NL_SEND_NO_SESSION", "Aucune session d'envoi active trouvée pour cette newsletter.");
// v2.23 - Texte de l'e-mail (était codé en dur EN/NL auparavant)
define("NLLAN_LATEST_NEWS", "Dernières actualités");
define("NLLAN_EMAIL_UNSUB_NOTE", "Vous avez reçu cet e-mail car vous êtes inscrit à notre newsletter.");
define("NLLAN_EMAIL_UNSUB_LINK", "Se désinscrire");
define("NLLAN_EMAIL_UNSUB_TAIL", "de cette liste de diffusion.");
define("NLLAN_UNKNOWN_AUTHOR", "Inconnu");
// v2.24 - Filtre par catégorie d'actualités
define("NLLAN_NEWS_CATEGORY", "Catégorie d'actualités");
define("NLLAN_NEWS_CATEGORY_ALL", "Toutes les catégories");
define("NLLAN_NEWS_CATEGORY_HELP", "N'inclure que les actualités de cette catégorie dans les newsletters. Les articles programmés (date de début future) ne sont jamais inclus.");
define("NLLAN_RECIPIENT_COUNT", "[x] abonné(s)");
define("NLLAN_SEARCH_MEMBERS", "Rechercher un membre par nom ou e-mail...");
define("NLLAN_SELECTED_MEMBERS", "Sélectionné(s)");

define("NLLAN_IMPORT_MANUAL", "Ajouter manuellement");
define("NLLAN_IMPORT_CSV", "Importer un fichier CSV");
define("NLLAN_EMAIL_FIELD", "Adresse e-mail");
define("NLLAN_NAME_FIELD", "Nom (facultatif)");
define("NLLAN_ADD_BUTTON", "Ajouter");

define("NLLAN_LOG_SENT", "Envoyé");
define("NLLAN_LOG_DELIVERED", "Délivré");
define("NLLAN_LOG_BOUNCED", "Rejeté");
define("NLLAN_LOG_FAILED", "Échec");
define("NLLAN_LOG_READ", "Lu");

define("NLLAN_UPGRADE_SUCCESS", "Mise à jour de la base de données terminée !");
define("NLLAN_INSTALL_SUCCESS", "Plugin installé avec succès !");

// v2.0 - Send functionality
define("NLLAN_SEND_NEWSLETTER", "Envoyer la newsletter");
define("NLLAN_CONFIRM_SEND", "Êtes-vous sûr de vouloir envoyer cette newsletter à [x] abonnés ?");
define("NLLAN_SENT_SUCCESS", "Newsletter ajoutée à la file d'attente - envoyée à [x] abonné(s).");
define("NLLAN_NO_RECIPIENTS", "Aucun abonné trouvé - envoi annulé.");

// v2.x - Public subscription form (front-end)
define("LAN_NL_SUBSCRIBE_TITLE", "Inscrivez-vous à notre newsletter");
define("LAN_NL_SUBSCRIBE_NAME", "Nom");
define("LAN_NL_SUBSCRIBE_EMAIL", "Adresse e-mail");
define("LAN_NL_SUBSCRIBE_BUTTON", "S'abonner");
define("LAN_NL_SUBSCRIBE_REQUIRED", "Veuillez remplir tous les champs obligatoires.");
define("LAN_NL_SUBSCRIBE_INVALID_EMAIL", "Veuillez saisir une adresse e-mail valide.");
define("LAN_NL_SUBSCRIBE_GDPR_CONSENT", "J'accepte que mes données soient stockées et traitées pour la réception de la newsletter.");
define("LAN_NL_SUBSCRIBE_GDPR_HELP", "Vous pouvez consulter notre politique de confidentialité ici : [x]");
define("LAN_NL_SUBSCRIBE_PRIVACY_POLICY", "Politique de confidentialité");
define("LAN_NL_SUBSCRIBE_GDPR_REQUIRED", "Vous devez accepter la politique de confidentialité pour vous abonner.");
define("LAN_NL_SUBSCRIBE_SUCCESS_NEW", "Merci pour votre inscription ! Vous recevrez bientôt notre newsletter.");
define("LAN_NL_SUBSCRIBE_SUCCESS_EXISTING", "Merci ! Vous êtes désormais inscrit à notre newsletter.");
define("LAN_NL_SUBSCRIBE_ALREADY", "Vous êtes déjà inscrit à notre newsletter.");
define("LAN_NL_SUBSCRIBE_ERROR", "Une erreur s'est produite lors du traitement de votre inscription. Veuillez réessayer plus tard.");
define("LAN_NL_SUBSCRIBE_TOKEN_ERROR", "Requête invalide. Rafraîchissez la page et réessayez.");

// v2.x - Preferences page
define("LAN_NL_PREFERENCES_TITLE", "Préférences");
define("NLLAN_PREFERENCES_TITLE", "Préférences générales");
define("NLLAN_CAPTCHA_TOGGLE", "Protection captcha");
define("NLLAN_CAPTCHA_HELP", "Activez le captcha pour prévenir le spam sur le formulaire d'inscription public.");

// v2.x - Include site logo in emails
define("NLLAN_INCLUDE_LOGO_TOGGLE", "Ajouter un logo aux e-mails");
define("NLLAN_INCLUDE_LOGO_HELP", "Ajoutez automatiquement le logo du site en haut de chaque e-mail de newsletter (s'il est défini dans Informations sur le site).");

// v2.x - Include latest news in emails
define("NLLAN_INCLUDE_NEWS_TOGGLE", "Ajouter les dernières actualités");
define("NLLAN_INCLUDE_NEWS_HELP", "Ajoutez les actualités les plus récentes de votre site en bas de chaque e-mail de newsletter (si le plugin Actualités est actif).");
define("NLLAN_NEWS_COUNT", "Nombre d'actualités");

define("NLLAN_RECIPIENTS_INTRO", "Ajoutez des abonnés manuellement un par un, ou importez un fichier CSV avec plusieurs noms à la fois. Les utilisateurs importés sont enregistrés comme membres e107 avec la classe Newsletter activée.");
define("NLLAN_SEARCH_NEWSLETTERS", "Rechercher des newsletters...");
define("NLLAN_SEARCH_RECIPIENTS", "Rechercher par nom ou e-mail...");
define("NLLAN_SEARCH_LOG", "Rechercher par e-mail, newsletter ou détails...");
define("NLLAN_MANUAL_ADD_HEADING", "Saisie manuelle");
define("NLLAN_CSV_IMPORT_HEADING", "Import CSV");
define("NLLAN_CSV_IMPORT_HELP", "Téléchargez un fichier CSV avec des colonnes pour l'adresse e-mail et le nom. Le système détecte automatiquement quelles colonnes contiennent les e-mails et les noms.");
define("NLLAN_CSV_TIP", "Astuce : cliquez d'abord sur « Télécharger le modèle » pour voir le format attendu, remplissez-le dans Excel ou Google Sheets, puis téléversez-le.");
define("NLLAN_DOWNLOAD_TEMPLATE", "Télécharger le modèle CSV");
define("NLLAN_UPLOAD_PREVIEW", "Téléverser et prévisualiser");
define("NLLAN_ADD_SUBSCRIBER", "Ajouter un abonné");
define("NLLAN_NO_SUBSCRIBERS_FOUND", "Aucun abonné à la newsletter trouvé.");
define("NLLAN_NO_SUBSCRIBERS_HELP", "Pour ajouter des abonnés, utilisez le formulaire « Saisie manuelle » ci-dessus ou importez un fichier CSV. Tous les utilisateurs importés recevront automatiquement la classe Newsletter (ID 3).");
define("NLLAN_NAME_REQUIRED", "Saisissez un nom pour l'abonné");
define("NLLAN_INVALID_EMAIL", "Adresse e-mail invalide");
define("NLLAN_SUBSCRIBER_ADDED", "Abonné %s (%s) ajouté avec succès.");
define("NLLAN_USER_CREATE_FAILED", "Échec de la création du compte utilisateur");
define("NLLAN_SELECT_CSV_FILE", "Sélectionnez un fichier CSV");
define("NLLAN_NO_VALID_ROWS", "Aucune ligne valide trouvée dans le CSV");
define("NLLAN_IMPORT_SESSION_EXPIRED", "Session d'importation expirée. Téléversez à nouveau.");
define("NLLAN_CONFIRM_IMPORT", "Confirmer l'importation (%d utilisateurs)");
define("NLLAN_IMPORT_COMPLETE", "Importation terminée : %d abonné(s) ajouté(s).");
define("NLLAN_SKIPPED_DUPLICATES", "%d doublons ignorés : %s");
define("NLLAN_AND_MORE", "...et %d de plus");
define("NLLAN_ERRORS_LABEL", "Erreurs :");
define("NLLAN_NO_IMPORT_DATA", "Aucune donnée d'importation disponible");
define("NLLAN_CSV_PREVIEW_HEADING", "Prévisualisation de l'import CSV");
define("NLLAN_FOUND_VALID_ROWS", "%d lignes valides trouvées. Erreurs : %d");
define("NLLAN_MORE_ROWS", "... et %d lignes de plus");
define("NLLAN_HEADING_CREATE_NEWSLETTER", "Créer une newsletter");
define("NLLAN_HEADING_UPDATE_NEWSLETTER", "Mettre à jour la newsletter");
define("NLLAN_LOG_TITLE", "Livraison et suivi de lecture");
define("NLLAN_LOG_SENT", "Envoyé");
define("NLLAN_LOG_FAILED", "Échec");
define("NLLAN_LOG_READ", "Lu");
define("NLLAN_LOG_EVENT_TYPE", "Type d'événement");
define("NLLAN_LOG_ALL_EVENTS", "Tous les événements");
define("NLLAN_LOG_FROM_DATE", "À partir du");
define("NLLAN_LOG_TO_DATE", "Jusqu'au");
define("NLLAN_LOG_NO_ENTRIES", "Aucune entrée de journal trouvée correspondant à vos critères.");
define("NLLAN_LOG_EVENT", "Événement");
define("NLLAN_LOG_EMAIL", "E-mail");
define("NLLAN_LOG_NEWSLETTER", "Newsletter");
define("NLLAN_LOG_DETAILS", "Détails");
define("NLLAN_LOG_DATE_TIME", "Date/heure");
define("NLLAN_LOG_EXPORT_CSV", "Exporter en CSV");
define("NLLAN_LOG_CLEAR_LOG", "Effacer le journal");
define("NLLAN_LOG_CONFIRM_CLEAR", "Êtes-vous sûr de vouloir effacer toutes les entrées du journal ?");
define("NLLAN_LOG_SHOWING_500", "Les 500 entrées les plus récentes sont affichées. Utilisez les filtres pour affiner les résultats.");
define("NLLAN_LOG_CLEARED", "Journal effacé.");
define("NLLAN_LOG_USER_ID", "ID utilisateur");
define("NLLAN_SEND_ALL_FAILED", "Échec de l'envoi des e-mails. Vérifiez votre configuration e-mail.");
define("NLLAN_SEND_PARTIAL", "%s e-mail(s) n'ont pas pu être délivrés. Voir le journal de livraison pour les détails.");
define("NLLAN_USER_EXISTS_CLASS_ADDED", "L'utilisateur existait déjà - classe newsletter ajoutée");
define("NLLAN_USER_HAS_CLASS", "L'utilisateur a déjà la classe newsletter");
define("NLLAN_USER_CREATE_ERROR", "Erreur lors de la création de l'utilisateur : %s");
define("NLLAN_IMPORT_NONE", "Aucun abonné n'a été importé.");
define("NLLAN_WARNINGS_LABEL", "Avertissements :");
define("NLLAN_LINE", "Ligne");
define("NLLAN_CANCEL", "Annuler");
define("NLLAN_ID", "ID");
define("NLLAN_NAME", "Nom");
define("NLLAN_JOINED", "Inscrit le");
define("NLLAN_TOTAL_USERS", "Nombre total d'utilisateurs dans la base de données : %d");
define("NLLAN_NO_USERS_FOUND", "Aucun utilisateur trouvé.");
define("NLLAN_TAB_PENDING", "En attente de confirmation");
define("NLLAN_PENDING_TITLE", "Abonnés en attente");
define("NLLAN_PENDING_INTRO", "Utilisateurs inscrits via le menu mais pas encore confirmés. Ces entrées sont automatiquement supprimées après 24 heures.");
define("NLLAN_NO_PENDING", "Aucune confirmation en attente pour le moment.");
define("NLLAN_SUBMITTED", "Soumis");
define("NLLAN_EXPIRES_IN", "Expire dans");
define("NLLAN_ACTIONS", "Actions");
define("NLLAN_TIME_LEFT", "%dh %dm restants");
define("NLLAN_CONFIRM_DELETE_PENDING", "Supprimer cette confirmation en attente ? L'utilisateur devra s'inscrire à nouveau.");
define("NLLAN_DELETE", "Supprimer");
define("NLLAN_CLEAN_EXPIRED", "Supprimer tous les expirés");
define("NLLAN_PENDING_DELETED", "Confirmation en attente supprimée.");
define("NLLAN_CLEANED_EXPIRED", "%d confirmation(s) en attente expirée(s) supprimée(s).");
define("NLLAN_NOTHING_EXPIRED", "Aucune confirmation en attente expirée à nettoyer.");
define("NLLAN_LOG_FILTER", "Filtrer");
define("NLLAN_LOG_RESET", "Réinitialiser");
define("NLLAN_SAVE_AS_NEWS", "Enregistrer comme actualité");
define("NLLAN_CONFIRM_SAVE_AS_NEWS", "Enregistrer cette newsletter comme actualité, visible uniquement par les membres ?");
define("NLLAN_SAVED_AS_NEWS", "La newsletter « [x] » a été enregistrée comme actualité (visible uniquement par les membres).");
define("NLLAN_SAVE_AS_NEWS_FAILED", "La newsletter n'a pas pu être enregistrée comme actualité.");
define("NLLAN_NEWS_CATEGORY_NAME", "Newsletters");
define("NLLAN_LOGO_ALIGNMENT", "Alignement du logo");
define("NLLAN_ALIGN_LEFT", "Gauche");
define("NLLAN_ALIGN_CENTER", "Centre");
define("NLLAN_ALIGN_RIGHT", "Droite");