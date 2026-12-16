<?php
namespace api;

class OauthUi {

	/**
	 * Ce qu'un scope ouvre à l'application, la phrase d'une conséquence de `\main\DesignUi::getWeigh()`.
	 *
	 * Chaque phrase nomme ce que les ressources du domaine exposent, et les données personnelles qu'elles
	 * portent : `ApiScopeConsequenceSentinel` échoue quand une ressource change de domaine ou s'y ajoute.
	 */
	public function getConsequence(string $name, string $client): string {

		$client = '<b>'.encode($client).'</b>';

		return match($name) {
			'general:read' => s("L'application {client} pourra lire les informations générales de la structure, les membres de l'équipe avec leur nom et leur adresse électronique, leurs rôles et les invitations en cours, et pour chaque salarié son contrat, ses absences avec leur motif, maladie et accident du travail compris, ses présences et son temps de travail, ainsi que les notes de la structure, celles réservées aux administrateurs comprises, avec leur texte et leurs photos, leurs carnets et les objets auxquels elles sont rattachées.", ['client' => $client]),
			'general:write' => s("L'application {client} pourra lire et modifier les informations générales de la structure, les membres de l'équipe avec leur nom et leur adresse électronique, leurs rôles et les invitations en cours, et pour chaque salarié son contrat, ses absences avec leur motif, maladie et accident du travail compris, ses présences et son temps de travail, ainsi que les notes de la structure, celles réservées aux administrateurs comprises, avec leur texte et leurs photos, leurs carnets et les objets auxquels elles sont rattachées. Elle pourra écrire, modifier, épingler et supprimer des notes, choisir qui les lit et à quoi elles se rattachent, et créer, renommer et supprimer des carnets. Elle pourra aussi faire entrer dans l'équipe toute personne à qui elle transmet un lien d'invitation, avec le rôle de son choix sauf administrateur.", ['client' => $client]),
			'production:read' => s("L'application {client} pourra lire le planning de culture, les séries, les interventions, les récoltes et le temps passé par chacun, mais aussi le parcellaire, le matériel et son entretien, les relevés de pluie et de compteurs d'eau, la bibliothèque d'espèces et de variétés, les itinéraires techniques, les produits phytosanitaires et les fournisseurs.", ['client' => $client]),
			'production:write' => s("L'application {client} pourra lire et modifier le planning de culture, les séries, les interventions, les récoltes et le temps passé par chacun, mais aussi le parcellaire, le matériel et son entretien, les relevés de pluie et de compteurs d'eau, la bibliothèque d'espèces et de variétés, les itinéraires techniques, les produits phytosanitaires et les fournisseurs.", ['client' => $client]),
			'general.structure:read' => s("L'application {client} pourra lire les informations générales de la structure, avec son identité légale, son adresse postale et électronique, sa présentation, sa position, sa surface et son sol, le nombre de personnes qui y travaillent, la part de chaque circuit dans ses ventes, ses productions déclarées, son régime et son numéro de TVA, ses notes de stock et ses réglages de culture.", ['client' => $client]),
			'general.structure:write' => s("L'application {client} pourra lire les informations générales de la structure, avec son identité légale, son adresse postale et électronique, sa présentation, sa position, sa surface et son sol, le nombre de personnes qui y travaillent, la part de chaque circuit dans ses ventes, ses productions déclarées, son régime et son numéro de TVA, ses notes de stock et ses réglages de culture. Elle pourra modifier la position, la surface et le sol de la structure, le nombre de personnes qui y travaillent et la part de chaque circuit dans ses ventes, et ajouter, modifier ou supprimer ses productions déclarées.", ['client' => $client]),
			'general.team:read' => s("L'application {client} pourra lire les membres de l'équipe avec leur nom, leur photo et leur adresse électronique, leurs rôles et ce que chacun permet, et les invitations en cours avec l'adresse de la personne invitée.", ['client' => $client]),
			'general.team:write' => s("L'application {client} pourra lire les membres de l'équipe avec leur nom, leur photo et leur adresse électronique, leurs rôles et ce que chacun permet, et les invitations en cours avec l'adresse de la personne invitée. Elle pourra faire entrer dans l'équipe toute personne à qui elle transmet un lien d'invitation, avec le rôle de son choix sauf administrateur, et décider ce que chaque rôle ouvre dans Ouvretaferme, planning, ventes et comptabilité compris. Elle pourra aussi supprimer un rôle ou une invitation, et changer le rôle d'un membre ou le retirer de l'équipe, sauf les administrateurs.", ['client' => $client]),
			'general.hr:read' => s("L'application {client} pourra lire, pour chaque salarié, son contrat, ses présences, ses absences avec leur motif, maladie et accident du travail compris, et son temps de travail. Elle saura, sans son nom, à quel membre de l'équipe chaque ligne se rapporte.", ['client' => $client]),
			'general.hr:write' => s("L'application {client} pourra lire, pour chaque salarié, son contrat, ses présences, ses absences avec leur motif, maladie et accident du travail compris, et son temps de travail. Elle saura, sans son nom, à quel membre de l'équipe chaque ligne se rapporte. Elle pourra suivre un membre de l'équipe comme salarié, ajouter, modifier et supprimer ses présences, ce qui déplace ou supprime le contrat qui s'y rattache, et ses absences, validées dès leur saisie. Elle pourra aussi saisir son temps de travail d'une journée, qui remplace celui déjà saisi.", ['client' => $client]),
			'general.notes:read' => s("L'application {client} pourra lire les notes de la structure, celles réservées aux administrateurs comprises, avec leur texte et leurs photos, leurs carnets et les objets auxquels elles sont rattachées.", ['client' => $client]),
			'general.notes:write' => s("L'application {client} pourra lire les notes de la structure, celles réservées aux administrateurs comprises, avec leur texte et leurs photos, leurs carnets et les objets auxquels elles sont rattachées. Elle pourra écrire, modifier, épingler et supprimer des notes, choisir qui les lit et à quoi elles se rattachent, et créer, renommer et supprimer des carnets.", ['client' => $client]),
			'general.webhooks:read' => s("L'application {client} pourra lire les abonnements aux webhooks de la clé, avec le domaine et le chemin de l'adresse qui reçoit les messages, les événements suivis, l'état de chaque abonnement et le journal de ses envois.", ['client' => $client]),
			'general.webhooks:write' => s("L'application {client} pourra lire les abonnements aux webhooks de la clé, avec le domaine et le chemin de l'adresse qui reçoit les messages, les événements suivis, l'état de chaque abonnement et le journal de ses envois. Elle pourra en créer, qui enverront à l'adresse de son choix les événements que la clé peut lire, les suspendre, les reprendre ou les réactiver, relancer la vérification de leur adresse, leur envoyer un message d'essai, changer leur secret de signature, renvoyer un message et les supprimer.", ['client' => $client]),
			'production.parcel:read' => s("L'application {client} pourra lire le parcellaire, avec le contour et la position des zones et des parcelles et leurs planches, ainsi que les pluviomètres et les relevés de pluie, les compteurs d'eau et leurs relevés.", ['client' => $client]),
			'production.parcel:write' => s("L'application {client} pourra lire et modifier le parcellaire, avec le contour et la position des zones et des parcelles et leurs planches, ainsi que les pluviomètres et les relevés de pluie, les compteurs d'eau et leurs relevés.", ['client' => $client]),
			'production.equipment:read' => s("L'application {client} pourra lire le matériel et les intrants, ainsi que le carnet d'entretien du matériel suivi, avec ses relevés de compteur, les entretiens prévus et les entretiens faits.", ['client' => $client]),
			'production.equipment:write' => s("L'application {client} pourra lire et modifier le matériel et les intrants, ainsi que le carnet d'entretien du matériel suivi, avec ses relevés de compteur, les entretiens prévus et les entretiens faits.", ['client' => $client]),
			'production.crops:read' => s("L'application {client} pourra lire le planning de culture, avec les séries, leurs cultures et ce qui en a été récolté, la répartition de leurs variétés et l'occupation des planches, ainsi que le prévisionnel par espèce.", ['client' => $client]),
			'production.crops:write' => s("L'application {client} pourra lire et modifier le planning de culture, avec les séries, leurs cultures et ce qui en a été récolté, la répartition de leurs variétés et l'occupation des planches, ainsi que le prévisionnel par espèce. La suppression d'une série ou de l'une de ses cultures supprime aussi ses interventions, ses récoltes et le temps passé dessus.", ['client' => $client]),
			'production.tasks:read' => s("L'application {client} pourra lire les interventions, avec leurs actions, leurs catégories, leurs méthodes, les traitements et les récoltes, et leurs commentaires, ainsi que les rappels du planning et le temps passé par chacun. Elle saura, sans son nom, quel membre de l'équipe a passé ce temps, écrit chaque commentaire, reçu chaque intervention et fait chaque rappel.", ['client' => $client]),
			'production.tasks:write' => s("L'application {client} pourra lire et modifier les interventions, avec leurs actions, leurs catégories, leurs méthodes, les traitements et les récoltes, et leurs commentaires, ainsi que les rappels du planning et le temps passé par chacun. Elle saura, sans son nom, quel membre de l'équipe a passé ce temps, écrit chaque commentaire, reçu chaque intervention et fait chaque rappel.", ['client' => $client]),
			'production.library:read' => s("L'application {client} pourra lire la bibliothèque d'espèces et de variétés, avec leurs familles, leurs étiquettes, leurs calibres et le référentiel national des variétés, ainsi que les fournisseurs.", ['client' => $client]),
			'production.library:write' => s("L'application {client} pourra lire et modifier la bibliothèque d'espèces et de variétés, avec leurs familles, leurs étiquettes, leurs calibres et le référentiel national des variétés, ainsi que les fournisseurs.", ['client' => $client]),
			'production.sequence:read' => s("L'application {client} pourra lire les itinéraires techniques, avec leurs cultures, la répartition de leurs variétés et leurs interventions.", ['client' => $client]),
			'production.sequence:write' => s("L'application {client} pourra lire et modifier les itinéraires techniques, avec leurs cultures, la répartition de leurs variétés et leurs interventions.", ['client' => $client]),
			'production.reference:read' => s("L'application {client} pourra lire le catalogue des aides agricoles et de leurs organismes, le catalogue national des produits phytosanitaires et de leurs usages, et le référentiel des besoins en fertilisation des cultures et des matières, avec ses sources.", ['client' => $client]),
			'learning.course:read' => s("L'application {client} pourra lire les formations de la structure avec leur présentation, leur prix et leur offre, leurs phases, leurs modules, leurs leçons avec leurs blocs, leurs images et les questions de leur quiz avec leurs choix, et la foire aux questions, brouillons compris, avec le lien de la discussion d'où vient chaque question. Elle pourra aussi lire le bilan de chaque formation en ligne, en nombres de lecteurs, de lecteurs qui l'ont terminée, de commentaires et d'avis, avec le temps passé par leçon et la réussite au quiz, sans le nom de personne.", ['client' => $client]),
			'learning.course:write' => s("L'application {client} pourra lire les formations de la structure avec leur présentation, leur prix et leur offre, leurs phases, leurs modules, leurs leçons avec leurs blocs, leurs images et les questions de leur quiz avec leurs choix, et la foire aux questions, brouillons compris, avec le lien de la discussion d'où vient chaque question. Elle pourra aussi lire le bilan de chaque formation en ligne, en nombres de lecteurs, de lecteurs qui l'ont terminée, de commentaires et d'avis, avec le temps passé par leçon et la réussite au quiz, sans le nom de personne. Elle pourra créer, modifier et supprimer les formations, leurs phases, leurs modules, leurs leçons, leurs blocs, leurs images et les questions de leur quiz avec leurs choix, publier une formation ou la repasser en brouillon, et fixer le prix d'une formation de réseau, que paieront les prochains inscrits aux dates qui n'ont pas leur propre prix. Elle pourra écrire, publier et supprimer les questions de la foire aux questions, qu'une fois publiées tout le monde lit sans compte. La suppression d'une leçon ou d'un module supprime aussi la progression, les commentaires et les réponses au quiz de ses lecteurs, et celle d'une question du quiz les réponses de ses lecteurs. La suppression d'une formation supprime aussi ses dates et leurs inscriptions, avec les liens de paiement encore dus et les ventes des inscriptions parties payer sans avoir payé, et la progression, les commentaires et les avis de ses lecteurs.", ['client' => $client]),
			'learning.session:read' => s("L'application {client} pourra lire les dates des formations avec leurs séances, leurs lieux, leurs places et leur prix, et les inscriptions à chaque date, avec le nom, l'adresse électronique, la structure et le statut de chaque stagiaire, l'état de son inscription et sa présence.", ['client' => $client]),
			'commercialisation:read' => s("L'application {client} pourra lire les produits avec leurs prix, leurs comptes de vente et leur stock, la composition des paniers, les clients avec leurs coordonnées, leur remise et le solde de leur cagnotte, leurs groupes et les prix qui leur sont réservés, les ventes avec leurs commentaires et le compte de chaque article, les factures et les paiements avec l'adresse de livraison du client et les références des paiements chez Stripe et SumUp, les marchés avec leurs ventes et leurs appareils de caisse, les boutiques avec leurs dates de vente, leurs points de livraison et les commandes passées à chaque date, ventes des producteurs d'une boutique collective comprises, et les catalogues avec leurs offres.", ['client' => $client]),
			'commercialisation:write' => s("L'application {client} pourra lire les produits avec leurs prix, leurs comptes de vente et leur stock, la composition des paniers, les clients avec leurs coordonnées, leur remise et le solde de leur cagnotte, leurs groupes et les prix qui leur sont réservés, les ventes avec leurs commentaires et le compte de chaque article, les factures et les paiements avec l'adresse de livraison du client et les références des paiements chez Stripe et SumUp, les marchés avec leurs ventes et leurs appareils de caisse, les boutiques avec leurs dates de vente, leurs points de livraison et les commandes passées à chaque date, ventes des producteurs d'une boutique collective comprises, et les catalogues avec leurs offres. Elle pourra créer, modifier et supprimer tout cela, sauf les boutiques, qu'elle ne pourra ni créer ni supprimer. Elle pourra envoyer aux clients par courriel les bons, les factures et leurs relances, envoyer un ticket de caisse à l'adresse de son choix, au nom de la structure, valider des factures, qui reçoivent un numéro définitif, et clore des marchés, ce qui signe leurs ventes. Annuler une vente ou une facture, ou retirer un de ses paiements, défait son rapprochement bancaire en comptabilité, et modifier la composition d'un panier réécrit le contenu des paniers déjà vendus, livrés, facturés ou encaissés sur un marché compris.", ['client' => $client]),
			'commercialisation.products:read' => s("L'application {client} pourra lire les produits avec leur description, leurs prix aux particuliers et aux professionnels, leurs comptes de vente dans le plan comptable et leur stock, avec chaque mouvement de stock et son commentaire, ainsi que les catégories, les unités de vente et la composition des paniers.", ['client' => $client]),
			'commercialisation.products:write' => s("L'application {client} pourra lire les produits avec leur description, leurs prix aux particuliers et aux professionnels, leurs comptes de vente dans le plan comptable et leur stock, avec chaque mouvement de stock et son commentaire, ainsi que les catégories, les unités de vente et la composition des paniers. Elle pourra créer, modifier et supprimer les produits, leurs catégories, leurs unités et la composition des paniers, et saisir le stock. Modifier le prix d'un produit modifie celui des offres qui le reprennent dans les catalogues, et modifier la composition d'un panier réécrit le contenu des paniers déjà vendus depuis la date où elle s'applique, livrés, facturés ou encaissés sur un marché compris. La suppression d'un produit supprime aussi l'historique de son stock, les prix réservés à des clients sur ce produit et ses offres dans les catalogues, et le retire des relevés de prix de ses réseaux ; la suppression d'une catégorie la retire de ses produits, et l'arrêt du suivi du stock d'un produit efface son historique.", ['client' => $client]),
			'commercialisation.customers:read' => s("L'application {client} pourra lire les clients avec leur nom, leur adresse électronique, leur téléphone, leurs adresses de facturation et de livraison, leur SIRET, leur numéro de TVA et leur adresse de facturation électronique, leur remise, leur moyen de paiement par défaut et le solde de leur cagnotte, ainsi que les groupes de clients et les prix réservés à un client ou à un groupe.", ['client' => $client]),
			'commercialisation.customers:write' => s("L'application {client} pourra lire les clients avec leur nom, leur adresse électronique, leur téléphone, leurs adresses de facturation et de livraison, leur SIRET, leur numéro de TVA et leur adresse de facturation électronique, leur remise, leur moyen de paiement par défaut et le solde de leur cagnotte, ainsi que les groupes de clients et les prix réservés à un client ou à un groupe. Elle pourra créer, modifier et supprimer les clients, leurs groupes et leurs prix réservés. Un client créé entre dans les contacts de la structure, et un changement de son adresse de facturation électronique passe sur son tiers en comptabilité. Un client ne se supprime que s'il n'a ni vente ni facture, et sa suppression supprime aussi ses prix réservés et ses invitations. Un prix réservé sur un produit à prix commun vaut pour toutes ses variantes.", ['client' => $client]),
			'commercialisation.sales:read' => s("L'application {client} pourra lire les ventes avec leurs articles et le compte de chacun dans le plan comptable, leur historique, leurs commentaires et l'adresse de livraison du client, les bons de livraison et de commande, les factures avec leurs textes, leurs dates d'envoi et de relance et leur PDF, les paiements avec le cahier de caisse où chacun est passé, les moyens de paiement et les réglages de vente. Elle saura, sans son nom, à quel client chaque vente, facture ou paiement se rapporte. L'historique d'une vente porte les références de ses paiements chez Stripe et SumUp.", ['client' => $client]),
			'commercialisation.sales:write' => s("L'application {client} pourra lire les ventes avec leurs articles et le compte de chacun dans le plan comptable, leur historique, leurs commentaires et l'adresse de livraison du client, les bons de livraison et de commande, les factures avec leurs textes, leurs dates d'envoi et de relance et leur PDF, les paiements avec le cahier de caisse où chacun est passé, les moyens de paiement et les réglages de vente. Elle saura, sans son nom, à quel client chaque vente, facture ou paiement se rapporte. L'historique d'une vente porte les références de ses paiements chez Stripe et SumUp. Elle pourra créer, modifier et supprimer les ventes et leurs articles, les faire passer du brouillon à la livraison ou à l'annulation, changer leur client, enregistrer et remplacer leurs paiements, créer, valider, annuler et supprimer les factures et les acomptes, et créer, modifier et supprimer les moyens de paiement. Elle pourra envoyer aux clients par courriel les bons de livraison, les bons de commande, les factures et leurs relances. Une facture validée reçoit un numéro définitif, et son envoi la clôt. Livrer une vente la fige et débite la cagnotte du client. Annuler une vente ou une facture, ou retirer un de ses paiements, défait son rapprochement bancaire en comptabilité, et changer le client d'une vente le change aussi sur ses opérations de caisse. Annuler la vente d'un producteur sur une boutique collective la retire de la commande groupée que la structure qui tient la boutique reçoit.", ['client' => $client]),
			'commercialisation.market:read' => s("L'application {client} pourra lire les marchés avec leurs ventes, leurs articles et leurs paiements, et les appareils de caisse qui y ont servi avec leur identifiant. Elle saura, sans son nom, à quel client une vente se rapporte.", ['client' => $client]),
			'commercialisation.market:write' => s("L'application {client} pourra lire les marchés avec leurs ventes, leurs articles et leurs paiements, et les appareils de caisse qui y ont servi avec leur identifiant. Elle saura, sans son nom, à quel client une vente se rapporte. Elle pourra créer, ouvrir, clore et supprimer un marché, changer ses prix pendant la vente, y encaisser des ventes avec leurs articles, leur remise et leurs paiements, les rattacher à un client ou en faire une vente ordinaire. Clore un marché signe ses ventes. Elle pourra envoyer le ticket d'une vente par courriel à l'adresse de son choix, au nom de la structure, et enregistrer un appareil de caisse sur un marché, qui y envoie ensuite des ventes déjà payées.", ['client' => $client]),
			'commercialisation.shops:read' => s("L'application {client} pourra lire les boutiques avec leurs réglages, leur adresse électronique, leurs instructions de paiement par virement ou sur place et les clients ou les groupes à qui elles sont réservées, leurs dates de vente, leurs points de livraison avec leur adresse, leurs rayons et la participation des producteurs aux boutiques collectives avec leur nom, ainsi que les catalogues et leurs offres. Elle pourra aussi lire les commandes passées à chaque date de vente avec leurs articles et le compte de chacun dans le plan comptable, le commentaire de la structure sur chaque vente, le commentaire et l'adresse de livraison du client, et, sur une boutique collective que la structure tient, les ventes de chaque producteur. Elle saura, sans son nom, à quel client chaque commande se rapporte.", ['client' => $client]),
			'commercialisation.shops:write' => s("L'application {client} pourra lire les boutiques avec leurs réglages, leur adresse électronique, leurs instructions de paiement par virement ou sur place et les clients ou les groupes à qui elles sont réservées, leurs dates de vente, leurs points de livraison avec leur adresse, leurs rayons et la participation des producteurs aux boutiques collectives avec leur nom, ainsi que les catalogues et leurs offres. Elle pourra aussi lire les commandes passées à chaque date de vente avec leurs articles et le compte de chacun dans le plan comptable, le commentaire de la structure sur chaque vente, le commentaire et l'adresse de livraison du client, et, sur une boutique collective que la structure tient, les ventes de chaque producteur. Elle saura, sans son nom, à quel client chaque commande se rapporte. Elle pourra modifier les réglages d'une boutique et son adresse électronique, créer et modifier ses dates de vente avec leurs heures d'ouverture des commandes, créer, modifier et supprimer ses points de livraison et ses rayons, et créer, modifier et supprimer les catalogues et leurs offres. Elle ne pourra ni créer ni supprimer une boutique, ni supprimer une date de vente. Sur une boutique collective, elle pourra proposer un catalogue de la structure aux prochaines dates et choisir le moyen de paiement de la structure, et si la structure tient la boutique, ranger ou retirer les catalogues des producteurs et donner à chacun son libellé. La suppression d'un catalogue le retire des boutiques collectives.", ['client' => $client]),
			'accounting:read' => s("L'application {client} pourra lire les écritures, les journaux, le plan comptable, les trames de saisie, les tiers avec leurs coordonnées et les exercices, avec le FEC, le grand livre, la balance et les états financiers, les comptes bancaires avec leur solde et leurs opérations, et les annotations de l'équipe avec le nom de leur auteur, les cahiers de caisse, les factures électroniques, les immobilisations et les déclarations de TVA, ainsi que les justificatifs avec leurs fichiers, le dossier où ils sont rangés et ce que la lecture en a relevé.", ['client' => $client]),
			'accounting:write' => s("L'application {client} pourra lire les écritures, les journaux, le plan comptable, les trames de saisie, les tiers avec leurs coordonnées et les exercices, avec le FEC, le grand livre, la balance et les états financiers, les comptes bancaires avec leur solde et leurs opérations, et les annotations de l'équipe avec le nom de leur auteur, les cahiers de caisse, les factures électroniques, les immobilisations et les déclarations de TVA, ainsi que les justificatifs avec leurs fichiers, le dossier où ils sont rangés et ce que la lecture en a relevé. Elle pourra créer, modifier et supprimer les journaux, les comptes du plan comptable, les trames de saisie et les tiers, créer et modifier les exercices, les comptes bancaires, les cahiers de caisse et les immobilisations, modifier et supprimer les opérations de caisse en brouillon et donner son compte ou son rapprochement bancaire à une opération validée, rattacher un tiers aux justificatifs qui le nomment, déposer des justificatifs et ajouter des pages à ceux qu'une application a déposés. Elle ne pourra ni saisir ni modifier une écriture, une opération bancaire, une facture électronique ou une déclaration de TVA, ni modifier ou supprimer un justificatif.", ['client' => $client]),
			'accounting.entries:read' => s("L'application {client} pourra lire les écritures, les journaux, le plan comptable, les trames de saisie et les tiers avec leur nom, leur SIRET, leur numéro de TVA, leur adresse et leur adresse de facturation électronique, ainsi que les exercices avec leur régime fiscal et leur forme juridique. Elle pourra aussi lire le FEC, le grand livre et la balance de chaque exercice, qui reprennent toutes les écritures, banque et caisse comprises, et les états financiers des exercices clos.", ['client' => $client]),
			'accounting.entries:write' => s("L'application {client} pourra lire les écritures, les journaux, le plan comptable, les trames de saisie et les tiers avec leur nom, leur SIRET, leur numéro de TVA, leur adresse et leur adresse de facturation électronique, ainsi que les exercices avec leur régime fiscal et leur forme juridique. Elle pourra aussi lire le FEC, le grand livre et la balance de chaque exercice, qui reprennent toutes les écritures, banque et caisse comprises, et les états financiers des exercices clos. Elle pourra créer, modifier et supprimer les journaux, les comptes du plan comptable, les trames de saisie et les tiers, un journal, un compte ou un tiers ne se supprimant que si aucune écriture ne l'emploie, et un tiers créé ou supprimé se rattachant aux justificatifs qui le nomment ou s'en détachant. Elle pourra créer un exercice et modifier son régime fiscal, sa forme juridique et ses associés, et son mode de tenue tant qu'il n'a aucune écriture ; sur un exercice clos, l'impôt sur les bénéfices et les associés seulement. Elle ne pourra ni saisir ni modifier une écriture.", ['client' => $client]),
			'accounting.bank:read' => s("L'application {client} pourra lire les comptes bancaires avec leur banque et leur solde, et leurs opérations avec le libellé de la banque, qui nomme souvent le payeur ou le bénéficiaire, et leur rapprochement avec les ventes, les factures et la caisse. Elle pourra aussi lire les annotations de l'équipe sur chaque opération, avec le nom de leur auteur.", ['client' => $client]),
			'accounting.bank:write' => s("L'application {client} pourra lire les comptes bancaires avec leur banque et leur solde, et leurs opérations avec le libellé de la banque, qui nomme souvent le payeur ou le bénéficiaire, et leur rapprochement avec les ventes, les factures et la caisse. Elle pourra aussi lire les annotations de l'équipe sur chaque opération, avec le nom de leur auteur. Elle pourra créer un compte bancaire et modifier son nom et son compte dans le plan comptable. Elle ne pourra ni importer, ni modifier, ni supprimer une opération.", ['client' => $client]),
			'accounting.cash:read' => s("L'application {client} pourra lire les cahiers de caisse avec leur solde, et leurs opérations avec leur montant, leur TVA, leur compte et leur libellé, qui peut nommer un client, et la vente, la facture, l'opération bancaire, le client ou le tiers d'où chacune vient.", ['client' => $client]),
			'accounting.cash:write' => s("L'application {client} pourra lire les cahiers de caisse avec leur solde, et leurs opérations avec leur montant, leur TVA, leur compte et leur libellé, qui peut nommer un client, et la vente, la facture, l'opération bancaire, le client ou le tiers d'où chacune vient. Elle pourra créer un cahier de caisse et modifier sa couleur, son rythme de validation et ses comptes, modifier et supprimer les opérations en brouillon, et donner son compte ou son rapprochement bancaire à une opération validée qui n'en a pas.", ['client' => $client]),
			'accounting.invoicing:read' => s("L'application {client} pourra lire les factures électroniques reçues et émises, avec leurs montants, leur TVA, leur règlement, leurs notes et leurs lignes, l'historique de leurs statuts sur la plateforme agréée, et l'adresse de facturation électronique du client ou du fournisseur. Les lignes, les notes, le motif d'un refus et le nom d'une pièce jointe, écrits par l'émetteur, et le commentaire de l'équipe peuvent nommer une personne.", ['client' => $client]),
			'accounting.asset:read' => s("L'application {client} pourra lire les immobilisations avec leur valeur, leur plan d'amortissement, leurs dépréciations, leurs révisions et leur sortie, et les subventions qui les financent.", ['client' => $client]),
			'accounting.asset:write' => s("L'application {client} pourra lire les immobilisations avec leur valeur, leur plan d'amortissement, leurs dépréciations, leurs révisions et leur sortie, et les subventions qui les financent. Elle pourra créer une immobilisation et modifier celles qui n'ont encore aucun amortissement, ce qui recalcule leur plan. Elle ne pourra ni en supprimer ni en céder.", ['client' => $client]),
			'accounting.vat:read' => s("L'application {client} pourra lire les déclarations de TVA, avec leur période, leur formulaire et les montants déclarés, et les dates de leur dépôt, de leur passage en comptabilité et de leur paiement.", ['client' => $client]),
			// `proof:*` est l'ancien nom (`ApiSetting::SCOPE_NAMES_RENAMED`), que l'écran d'admin montre encore sur un client qui le porte
			'accounting.proof:read', 'proof:read' => s("L'application {client} pourra lire les justificatifs de la structure, avec leurs fichiers, le dossier où ils sont rangés et ce que la lecture en a relevé.", ['client' => $client]),
			'accounting.proof:write', 'proof:write' => s("L'application {client} pourra lire les justificatifs de la structure, en déposer de nouveaux et ajouter des pages à ceux qu'une application a déposés, sans pouvoir les modifier ni les supprimer.", ['client' => $client]),
			'learning:read' => s("L'application {client} pourra lire les formations avec leur prix, leurs phases, leurs modules, leurs leçons et leur contenu, la foire aux questions, brouillons compris, et le bilan des formations en ligne, sans le nom de personne, ainsi que leurs dates et les inscriptions avec le nom, l'adresse électronique, la structure et le statut des stagiaires et leur présence.", ['client' => $client]),
			'learning:write' => s("L'application {client} pourra lire et modifier les formations avec leur prix, que paieront les prochains inscrits aux dates qui n'ont pas leur propre prix, leurs phases, leurs modules, leurs leçons et leur contenu, et la foire aux questions, qu'une fois publiée tout le monde lit sans compte. Elle pourra lire le bilan des formations en ligne, sans le nom de personne, leurs dates et les inscriptions avec le nom, l'adresse électronique, la structure et le statut des stagiaires et leur présence. La suppression d'une leçon ou d'un module supprime aussi la progression et les commentaires de ses lecteurs, et celle d'une formation ses dates et leurs inscriptions, avec les liens de paiement encore dus et les ventes des inscriptions parties payer sans avoir payé, et la progression, les commentaires et les avis de ses lecteurs.", ['client' => $client]),
		};

	}

	/**
	 * Le nom et l'icône d'un domaine ou d'un usage, les mêmes sur l'écran de consentement et sur la page des
	 * intégrations, où la personne retrouve l'application qu'elle a autorisée.
	 *
	 * @return array{0: string, 1: string}
	 */
	public function getDomainLabel(string $domain): array {

		return match($domain) {
			'general' => [s("Paramètres"), 'gear-fill'],
			'production' => [s("Production"), 'leaf'],
			'commercialisation' => [s("Vente"), 'basket'],
			'accounting' => [s("Gestion"), 'piggy-bank'],
			'learning' => [s("Formations"), 'book'],
			'accounting.proof', 'proof' => [s("Justificatifs"), 'paperclip'],
			'general.structure' => [s("Structure"), 'house-door'],
			'general.team' => [s("Équipe"), 'people'],
			'general.hr' => [s("Ressources humaines"), 'person-check'],
			'general.notes' => [s("Notes"), 'journal-text'],
			'general.webhooks' => [s("Webhooks"), 'bell'],
			'production.parcel' => [s("Parcellaire"), 'map'],
			'production.equipment' => [s("Matériel"), 'tools'],
			'production.crops' => [s("Cultures"), 'calendar3'],
			'production.tasks' => [s("Interventions"), 'check2-square'],
			'production.library' => [s("Espèces et variétés"), 'journal-bookmark'],
			'production.sequence' => [s("Itinéraires techniques"), 'signpost-split'],
			'production.reference' => [s("Référentiels"), 'database'],
			'commercialisation.products' => [s("Produits"), 'box-seam'],
			'commercialisation.customers' => [s("Clients"), 'person-vcard'],
			'commercialisation.sales' => [s("Ventes"), 'receipt'],
			'commercialisation.market' => [s("Marchés"), 'cart'],
			'commercialisation.shops' => [s("Boutiques"), 'shop'],
			'accounting.entries' => [s("Écritures"), 'journal-text'],
			'accounting.bank' => [s("Banque"), 'bank'],
			'accounting.cash' => [s("Caisse"), 'cash-coin'],
			'accounting.invoicing' => [s("Factures électroniques"), 'file-earmark-text'],
			'accounting.asset' => [s("Immobilisations"), 'building'],
			'accounting.vat' => [s("TVA"), 'calculator'],
			'learning.course' => [s("Contenu des formations"), 'mortarboard'],
			'learning.session' => [s("Dates et inscriptions"), 'people-fill'],
		};

	}

	/**
	 * L'écriture des justificatifs est leur dépôt. `writeOnly` n'est jamais proposé à la création d'une
	 * clé, il ne se lit que sur la carte d'une clé qui n'a pas la lecture (`ApiKeyLib::getAccesses()`).
	 */
	public function getRightLabel(string $domain, string $right): string {

		if(in_array($domain, ['accounting.proof', 'proof'], TRUE)) {

			return match($right) {
				'read' => s("Lecture"),
				'write' => s("Lecture et dépôt"),
				'writeOnly' => s("Dépôt")
			};

		}

		return match($right) {
			'read' => s("Lecture"),
			'write' => s("Lecture et écriture"),
			'writeOnly' => s("Écriture")
		};

	}

	/**
	 * Un ancien nom (`ApiSetting::SCOPE_NAMES_RENAMED`) porte le titre de son nouveau nom, et seule cette
	 * mention les distingue sur l'écran d'admin, où un client peut encore porter les deux.
	 */
	public function getRenamed(string $name): string {

		if(array_key_exists($name, ApiSetting::SCOPE_NAMES_RENAMED) === FALSE) {
			return '';
		}

		return s("ancien nom de {value}", '<span class="util-literal">'.encode(ApiSetting::SCOPE_NAMES_RENAMED[$name]).'</span>');

	}

	/**
	 * La tête d'une ligne de consentement, le domaine ou l'usage et ce que l'application pourra y faire.
	 */
	public function getScopeTitle(string $name): string {

		[$domain, $right] = explode(':', $name);
		[$label, ] = $this->getDomainLabel($domain);

		$label = '<b>'.$label.'</b>';

		if(in_array($domain, ['accounting.proof', 'proof'], TRUE)) {

			return match($right) {
				'read' => s("{value}, lecture", $label),
				'write' => s("{value}, lecture et dépôt", $label)
			};

		}

		return match($right) {
			'read' => s("{value}, lecture", $label),
			'write' => s("{value}, lecture et écriture", $label)
		};

	}

	/**
	 * Une conséquence de `\main\DesignUi::getWeigh()` par scope montré, sa phrase pliée sous sa tête.
	 *
	 * @param string[] $scopeNames
	 */
	public function getConsequences(array $scopeNames, string $client, bool $open): array {

		return array_map(fn($scopeName) => [
			'icon' => $this->getDomainLabel(strtok($scopeName, ':'))[1],
			'title' => $this->getScopeTitle($scopeName),
			'text' => $this->getConsequence($scopeName, $client),
			'open' => $open,
		], $scopeNames);

	}

	/**
	 * Tous les scopes et leur phrase, en un seul tableau pour que la colonne des accès garde sa largeur d'un
	 * domaine à l'autre. À la création, l'application n'a pas encore de nom et la phrase se lit sans lui.
	 * Sur un téléphone, la phrase passe sous le titre : à côté, elle n'aurait que la place que le titre laisse.
	 *
	 * @param array<string, string[]> $scopesByDomain
	 */
	public function getScopesHelp(array $scopesByDomain, string $client): string {

		$h = '<div class="stick-sm">';
			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Accès").'</th>';
						$h .= '<th class="hide-xs-down">'.s("Détail").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				foreach($scopesByDomain as $domain => $scopeNames) {

					[$label, $icon] = $this->getDomainLabel($domain);

					$h .= '<tbody class="tbody-group tbody-group-head">';
						$h .= '<tr class="tr-title">';
							$h .= '<td colspan="2">'.\Asset::icon($icon).' '.$label.'</td>';
						$h .= '</tr>';
					$h .= '</tbody>';

					$h .= '<tbody class="tbody-group-sub">';

						foreach($scopeNames as $scopeName) {

							$consequence = $this->getConsequence($scopeName, $client);

							$h .= '<tr class="tr-sub">';
								$h .= '<td>';
									$h .= '<div class="util-unit">'.$this->getScopeTitle($scopeName).'</div>';
									$h .= '<div class="util-annotation"><span class="util-literal">'.encode($scopeName).'</span> '.$this->getRenamed($scopeName).'</div>';
									$h .= '<div class="hide-sm-up">'.$consequence.'</div>';
								$h .= '</td>';
								$h .= '<td class="hide-xs-down">'.$consequence.'</td>';
							$h .= '</tr>';

						}

					$h .= '</tbody>';

				}

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que l'application ne verra pas, nommé domaine par domaine : une phrase générale (« aucune autre
	 * donnée ») ne dit pas à la personne ce qu'elle garde, et se lit fausse dès qu'un domaine s'élargit.
	 * Un domaine compte comme demandé dès que l'un de ses deux scopes l'est. NULL quand tout est demandé.
	 *
	 * Un domaine est une paire `<domaine>:read` et `<domaine>:write` de `ApiSetting::PERSONAL_SCOPE_NAMES`. Un
	 * scope d'usage (`production.parcel:read`) compte pour son domaine : la phrase ne nomme que ce qui reste
	 * entièrement fermé, et un ancien nom pour le domaine de son nom d'aujourd'hui
	 * (`ApiSetting::getNamesWithEnclosed()`).
	 *
	 * @param string[] $scopeNames
	 */
	public function getNotRequested(array $scopeNames, string $client, string $reference): ?string {

		$requested = array_map(fn($scopeName) => strtok($scopeName, '.:'), ApiSetting::getNamesWithEnclosed($scopeNames));

		$accesses = array_values(array_diff_key(
			array_intersect_key($this->getDomainAccesses(), array_flip($this->getDomains())),
			array_flip($requested)
		));

		if($accesses === []) {
			return NULL;
		}

		$last = array_pop($accesses);
		$list = ($accesses === []) ? $last : s("{list} ni {last}", ['list' => implode(', ', $accesses), 'last' => $last]);

		return s("L'application {client} n'aura pas accès {domains} de {reference}.", [
			'client' => '<b>'.encode($client).'</b>',
			'domains' => $list,
			'reference' => '<b>'.encode($reference).'</b>',
		]);

	}

	/**
	 * Les domaines de la page des clés, sans les justificatifs, usage de la comptabilité que la page propose
	 * aussi : la phrase des domaines non demandés dirait sinon « pas accès aux justificatifs » à une application
	 * qui reçoit `accounting:read`.
	 *
	 * @return string[]
	 */
	public function getDomains(): array {

		return array_values(array_filter(
			array_unique(array_map(fn($scopeName) => strtok($scopeName, ':'), array_filter(ApiSetting::PERSONAL_SCOPE_NAMES, fn($scopeName) => str_contains($scopeName, '.') === FALSE))),
			fn($domain) => in_array($domain.':read', ApiSetting::PERSONAL_SCOPE_NAMES, TRUE) and in_array($domain.':write', ApiSetting::PERSONAL_SCOPE_NAMES, TRUE)
		));

	}

	/**
	 * Chaque domaine précédé de sa préposition, qui se contracte selon l'article (« aux ventes », « à la
	 * comptabilité ») et ne peut donc pas s'écrire une fois dans la phrase. L'ordre est celui de la phrase
	 * des domaines non demandés, et non celui de `ApiSetting::PERSONAL_SCOPE_NAMES`, qui range la page des
	 * clés. `ApiScopeConsequenceSentinel` refuse un domaine de `getDomains()` qui n'a pas son libellé ici.
	 *
	 * @return array<string, string>
	 */
	public function getDomainAccesses(): array {

		return [
			'general' => s("à l'équipe"),
			'production' => s("à la production"),
			'commercialisation' => s("aux ventes"),
			'accounting' => s("à la comptabilité"),
			'learning' => s("aux formations"),
		];

	}

}
