<?php
namespace company;

/**
 * La nature d'un achat reçu, et les comptes qu'elle propose dans chaque plan.
 *
 * Un modèle ne choisit qu'une nature, jamais un compte : les comptes se lisent dans la table de la nature
 * pour le plan de la structure, puis selon le montant de la ligne quand la nature s'immobilise au-delà du
 * seuil. `getChoice()` reçoit en argument tout ce qui décide, et ne lit rien en base ni sur la structure
 * connectée. `getProposals()` lit pour elle le dictionnaire et ce que la structure a retenu, puis lui passe.
 *
 * Les comptes s'écrivent dans l'ordre agricole, général, association (`readPlan()`).
 */
class NatureLib {

	// D'où vient la nature proposée : retenue par la structure, tranchée par l'équipe, arbitrée pour le parc, ou
	// proposée par les réponses des modèles (`ReaderLib::arbitrate()`)
	const LOCAL = 'local';
	const DECIDED = 'decided';
	const SHARED = 'shared';
	const MODELS = 'models';

	// Une nature est celle du parc quand au moins ce nombre de structures la retiennent pour l'article (R17)
	const SHARED_MINIMUM = 5;

	const SEMENCES_PLANTS = 'semences_plants';
	const ENGRAIS_AMENDEMENTS = 'engrais_amendements';
	const PROTECTION_CULTURES = 'protection_cultures';
	const ALIMENTS_ANIMAUX = 'aliments_animaux';
	const PRODUITS_VETERINAIRES = 'produits_veterinaires';
	const HONORAIRES_VETERINAIRES = 'honoraires_veterinaires';
	const ANIMAUX = 'animaux';
	const PRODUITS_PRODUCTEURS = 'produits_producteurs';
	const REPAS_BOISSONS = 'repas_boissons';
	const EMBALLAGES = 'emballages';
	const FOURNITURES_CULTURE = 'fournitures_culture';
	const PETIT_OUTILLAGE = 'petit_outillage';
	const MATERIEL_MACHINES = 'materiel_machines';
	const SERRES_INSTALLATIONS = 'serres_installations';
	const VEHICULES = 'vehicules';
	const MOBILIER = 'mobilier';
	const MATERIEL_INFORMATIQUE = 'materiel_informatique';
	const PIECES_DETACHEES = 'pieces_detachees';
	const REPARATION_ENTRETIEN = 'reparation_entretien';
	const QUINCAILLERIE = 'quincaillerie';
	const MATERIAUX_CONSTRUCTION = 'materiaux_construction';
	const VETEMENTS_PROTECTION = 'vetements_protection';
	const PRODUITS_ENTRETIEN = 'produits_entretien';
	const FOURNITURES_BUREAU = 'fournitures_bureau';
	const ELECTRICITE = 'electricite';
	const GAZ = 'gaz';
	const EAU = 'eau';
	const CARBURANT_POMPE = 'carburant_pompe';
	const CARBURANT_CUVE = 'carburant_cuve';
	const HUILES_LUBRIFIANTS = 'huiles_lubrifiants';
	const TELECOM_INTERNET = 'telecom_internet';
	const LOGICIELS = 'logiciels';
	const HONORAIRES_CONSEIL = 'honoraires_conseil';
	const CONTROLES_CERTIFICATION = 'controles_certification';
	const FORMATION = 'formation';
	const COTISATIONS = 'cotisations';
	const ASSURANCES = 'assurances';
	const ASSURANCE_NON_DEDUCTIBLE = 'assurance_non_deductible';
	const ASSURANCE_EMPRUNT = 'assurance_emprunt';
	const FRAIS_BANCAIRES = 'frais_bancaires';
	const LOCATION_MATERIEL = 'location_materiel';
	const FERMAGE_LOYERS = 'fermage_loyers';
	const CHARGES_LOCATIVES = 'charges_locatives';
	const TRAVAUX_ENTREPRISE = 'travaux_entreprise';
	const FRAIS_PORT = 'frais_port';
	const ENVOIS_COLIS = 'envois_colis';
	const DEPLACEMENTS = 'deplacements';
	const COMMUNICATION = 'communication';
	const ACOMPTE = 'acompte';
	const CONSIGNE = 'consigne';
	const PARTS_SOCIALES = 'parts_sociales';
	const INDEMNITE_RECUE = 'indemnite_recue';
	const ACHAT_PERSONNEL = 'achat_personnel';
	const AUTRE_A_CLASSER = 'autre_a_classer';

	/**
	 * Le nom et la définition de chaque nature, que le classement reçoit et que la recherche de compte du livre
	 * des recettes lit par mot (`getAccountsByWord()`). La définition dit ce qui entre, puis, après « N'entre
	 * pas », ce qui n'entre pas.
	 */
	const DEFINITIONS = [
		self::SEMENCES_PLANTS => ['Semences et plants', 'Ce qui se met en terre : graines, plants, mottes, plaques de semis, bulbes, racines d\'endives à forcer, ail et pommes de terre de semence, mélanges de graines d\'engrais vert et de couvert (v-AGRO MULTILEG, SIMPLEMIX). Indices : vendeur semencier ou pépiniériste (ISITOP, Bapla\'nts, VALSOLEIL), mots plant, plaque, graines, semence, bulbe, certifié (CERT), calibre (40/55, >60). N\'entre pas : ail, oignon, échalote, pomme de terre ou herbe vendus au poids, en vrac ou en botte par un autre producteur, même avec un nom de variété (« Ail vrac AB », « Pomme de terre ratte AB », « Aillet / Ail d\'automne germidor ») : produits d\'autres producteurs ; graines à manger (« Graines de Courges AB », tournesol décortiqué).'],
		self::ENGRAIS_AMENDEMENTS => ['Engrais, amendements et terreaux', 'Engrais, chaux, amendements organiques ou minéraux (CALCIMER, PATENTKALI, sulfate de magnésie, BIOVI), terreaux et supports de semis (SMIX BIO TRAY, BLOCKBIO), starters et biostimulants de démarrage. N\'entre pas : produits phytosanitaires ou de biocontrôle (protection des cultures) ; graines d\'engrais vert (semences) ; sel et minéraux pour animaux (aliments).'],
		self::PROTECTION_CULTURES => ['Produits de protection des cultures', 'Produits phytosanitaires et de biocontrôle appliqués sur les cultures (BACIVERS), avec la redevance pour pollution diffuse facturée à côté. N\'entre pas : raticides, pièges et insecticides contre guêpes ou frelons dans les bâtiments (produits d\'entretien) ; pulvérisateur (petit outillage).'],
		self::ALIMENTS_ANIMAUX => ['Aliments pour animaux', 'Aliments composés, céréales, minéraux, sels, blocs et pierres à lécher, compléments pour les animaux d\'élevage (PREMIA GESTAN, SERENITE PONTE, AXION TARIE, BLOC SEL). N\'entre pas : médicaments et antiparasitaires (produits vétérinaires) ; graines vendues pour l\'alimentation humaine (produits d\'autres producteurs).'],
		self::PRODUITS_VETERINAIRES => ['Médicaments et produits vétérinaires', 'Médicaments, antiparasitaires, antibiotiques, obturateurs, produits de soin des animaux (Eprinex, Ivomec, Orbeseal, Tenaline). N\'entre pas : visite, acte ou analyse (actes vétérinaires) ; produit d\'hygiène pour les personnes.'],
		self::HONORAIRES_VETERINAIRES => ['Actes et analyses vétérinaires', 'Visite, acte, chirurgie, analyse de laboratoire ou bilan facturés pour un animal. N\'entre pas : médicaments de la même facture (produits vétérinaires) ; réfaction sanitaire sur un animal acheté (animaux achetés).'],
		self::ANIMAUX => ['Animaux achetés', 'Animaux vivants ou carcasses achetés à un éleveur ou un groupement (agneaux, porcelets, poussins, reproducteurs), avec les réfactions et saisies sanitaires qui en réduisent le prix (« Abcès non spécifiques… » suivi du numéro de l\'animal). N\'entre pas : cotisations interprofessionnelles retenues sur la même facture (cotisations) ; viande découpée ou transformée (produits d\'autres producteurs).'],
		self::PRODUITS_PRODUCTEURS => ['Produits d\'autres producteurs et artisans', 'Denrées et articles achetés prêts à vendre ou à cuisiner, à un producteur, un artisan ou un grossiste : légumes, fruits, herbes, œufs, miel, pain, farines, légumineuses, épicerie, produits laitiers, confitures, soupes, hydrolats, articles d\'artisans. Un légume vendu au poids, en vrac ou en botte par un maraîcher reste ici, même l\'ail, l\'oignon, l\'échalote ou la pomme de terre. N\'entre pas : ce qui se met en terre, quand le libellé dit plant, semence, bulbe, certifié ou un calibre (semences) ; café, boissons et en-cas consommés sur place (café et collations).'],
		self::REPAS_BOISSONS => ['Café, boissons et collations', 'Café, thé, capsules, boissons, biscuits et en-cas consommés sur place par l\'équipe ou offerts aux visiteurs (Dolce Gusto, Note d\'Espresso, Monster, Haribo). N\'entre pas : denrées revendues ou transformées (produits d\'autres producteurs) ; cafetière, cuillères, vaisselle (petit outillage).'],
		self::EMBALLAGES => ['Emballages et conditionnement', 'Ce qui part avec les produits vendus et ne revient pas : sacs kraft, sachets, pots, bocaux, verrines, bouteilles, capsules, bouchons, film étirable, sacs filet de vente, palettes et intercalaires perdus. N\'entre pas : bâches, ficelles et filets de culture (fournitures de culture) ; caisses, bacs, fûts et jerricans réutilisés (petit outillage) ; bouteille ou palette consignée (consigne).'],
		self::FOURNITURES_CULTURE => ['Fournitures de culture', 'Consommables des cultures qui s\'usent en une ou deux saisons : ficelle, tuteurs, liens, gaine, agrafes de toile de paillage, bâches et toiles, voiles, paillage, étiquettes à piquer, diffusant de serre (LUMIPRO), protège-arbres. N\'entre pas : objets réutilisés plusieurs années (bacs de semis, presse-mottes, paniers de récolte, sangles : petit outillage) ; agrafes d\'agrafeuse, sandow (quincaillerie).'],
		self::PETIT_OUTILLAGE => ['Outils et petit équipement', 'Outils tenus à la main sans moteur ni batterie, et leurs consommables : bêche, houe à manche, sarcloir, sécateur manuel, couteau, scie, clés, tournevis, serre-joints, étau, cric et treuil manuels, taloches, lames, forets, embouts, disques, meules, pierres à affûter. Aussi les contenants et objets de travail réutilisés : seaux, bacs, caisses, fûts, jerricans, brouettes, bacs de semis, presse-mottes, paniers de récolte, échelles, sangles, pulvérisateur manuel, câbles de démarrage, enrouleur, petites boîtes de rangement, et le petit équipement de cuisine ou de salle de pause (cafetière, cuillères). N\'entre pas : ce qui a un moteur, une batterie ou une prise, et les outils sur roues (matériel) ; étagères et meubles (mobilier) ; pièce de rechange d\'un outil (pièces détachées) ; lampes et torches (quincaillerie).'],
		self::MATERIEL_MACHINES => ['Matériel et machines', 'Machines et appareils à moteur, à batterie ou électriques : tronçonneuse, débroussailleuse, coupe-branches, perceuse, visseuse, compresseur, station d\'affûtage, sécateur électrique, taille-haie, batterie et chargeur d\'outil, mixeur, déshydrateur, panneau chauffant, capteur. Aussi les outils de culture sur roues ou sur châssis (houe maraîchère à roues, récolteuse à mesclun, semoir) et les tracteurs et engins agricoles. N\'entre pas : outils à main (petit outillage) ; serres et tunnels (serres et installations) ; voiture, utilitaire ou remorque routière (véhicules).'],
		self::SERRES_INSTALLATIONS => ['Serres, tunnels et installations fixes', 'Serre, tunnel, abri ou installation technique fixée au sol ou à un bâtiment (ossature de serre, chambre froide, cuve, installation d\'irrigation complète). N\'entre pas : film, voile, diffusant (fournitures de culture) ; tuyaux et raccords achetés seuls (quincaillerie) ; travaux faits par une entreprise (travaux).'],
		self::VEHICULES => ['Véhicules', 'Achat d\'une voiture, d\'un utilitaire, d\'un camion ou d\'une remorque routière. N\'entre pas : tracteur et engin agricole (matériel) ; location (location) ; pièces et accessoires (pièces détachées) ; réparation (réparations).'],
		self::MOBILIER => ['Mobilier et rangements', 'Meubles et grands rangements : étagères, rayonnages, armoires, bureaux, chaises, tables, meuble sous évier, vestiaires. N\'entre pas : boîtes, coffrets et kits de rangement (petit outillage) ; fournitures de bureau.'],
		self::MATERIEL_INFORMATIQUE => ['Informatique et téléphones', 'Ordinateurs, écrans, tablettes, téléphones, imprimantes, drones, casques audio, chargeurs, coques et protections d\'écran. N\'entre pas : réparation d\'un téléphone (réparations) ; pièce interne de rechange, écran ou batterie de téléphone (pièces détachées) ; logiciel (logiciels) ; terminal de paiement loué (location).'],
		self::PIECES_DETACHEES => ['Pièces détachées et accessoires', 'Pièces de rechange et accessoires achetés seuls pour un véhicule, une machine, un outil ou un téléphone : pneus, chambres, filtres, écrous de roue, feux, bouchon de vidange, lanceur, roues, mèches de réparation, dents et disques de houe, ergots, écran ou batterie de téléphone, galerie de toit, porte-carte grise, stickers de plaque. N\'entre pas : main-d\'œuvre, dépannage ou prestation d\'un garage ou d\'un réparateur (réparations) ; huiles et liquides (huiles et lubrifiants).'],
		self::REPARATION_ENTRETIEN => ['Réparations par un professionnel', 'Réparation, entretien ou dépannage fait par un garage, un concessionnaire ou un réparateur sur un véhicule, une machine ou un téléphone, avec les pièces et petites fournitures qu\'il pose et facture avec : main-d\'œuvre (MO), prise en charge, dépannage, « pose comprise », kit posé, petites fournitures. N\'entre pas : pièce achetée seule chez un marchand (pièces détachées) ; travaux sur un bâtiment ou un terrain (travaux).'],
		self::QUINCAILLERIE => ['Quincaillerie, plomberie et électricité', 'Petites fournitures de fixation, de réseau et d\'atelier : vis, boulons, écrous, chevilles, équerres, tiges filetées, agrafes d\'agrafeuse, colles, mastics, mousse expansive, adhésifs, sandow, peinture en aérosol, pinceaux, huile de lin, graisse et lubrifiant en aérosol, piles, ampoules, réglettes, lampes et torches, câbles et gaines électriques, boîtes de dérivation, contacteurs, thermostats, détendeur de gaz, tuyaux, raccords, coudes, vannes, bondes et trop-pleins, pièces de plomberie et d\'irrigation. N\'entre pas : ce qui devient une partie du bâtiment (matériaux) ; outils (petit outillage).'],
		self::MATERIAUX_CONSTRUCTION => ['Matériaux de construction', 'Matériaux qui deviennent une partie d\'un bâtiment ou d\'un aménagement : bois de charpente, chevrons, bastaings, lambourdes, planches, plinthes, panneaux, plaques de plâtre, rails et montants, isolants, tôles et bacs acier, polycarbonate, ciment, colle à carrelage, enduit, ragréage, bandes à joint, sable, gravier, granulats, treillis, géotextile, gouttières, ventilation, sanitaires (WC, douche, receveur, abattant), peinture en pot. N\'entre pas : visserie, colle, mastic, raccords, bondes et pièces de plomberie (quincaillerie) ; travaux faits et facturés par une entreprise (travaux).'],
		self::VETEMENTS_PROTECTION => ['Vêtements de travail et protections', 'Vêtements de travail et protections individuelles : gants, vêtements de pluie, pantalons, combinaisons, vestes, chaussettes et chaussures de travail, lunettes, masques, casques antibruit. N\'entre pas : vêtement de ville ou d\'enfant (achat personnel) ; vêtement d\'artisan acheté pour être revendu (produits d\'autres producteurs).'],
		self::PRODUITS_ENTRETIEN => ['Produits d\'entretien, d\'hygiène et contre les nuisibles', 'Nettoyage des locaux, hygiène des mains et lutte contre les nuisibles dans les bâtiments : javel, lessive, percarbonate, parfum de linge, éponges, chiffons, brosses, serviettes, savon, gel pour les mains, raticides, pièges et nasses, insecticides contre guêpes et frelons. N\'entre pas : produit appliqué sur les cultures (protection des cultures) ; cosmétique ou soin du corps (achat personnel).'],
		self::FOURNITURES_BUREAU => ['Fournitures de bureau', 'Papier, ramettes, stylos, marqueurs, classeurs, dossiers, pochettes, agendas, carnets, notes adhésives, colle en bâton, tapis de découpe, bobines de terminal de paiement. N\'entre pas : ordinateur, imprimante (informatique) ; meuble de bureau (mobilier).'],
		self::ELECTRICITE => ['Électricité', 'Tout ce que porte une facture d\'électricité : abonnement, consommation, heures pleines et creuses, acheminement, composantes, mécanisme de capacité, certificats, accise, CTA, index, remises, frais de branchement d\'Enedis, et les mensualités d\'acompte d\'un fournisseur d\'électricité (« Acompte sur mensualité » chez ilek). N\'entre pas : travaux de tranchée ou de raccordement faits par une entreprise (travaux).'],
		self::GAZ => ['Gaz', 'Propane et butane en bouteille ou en citerne, même pour un chariot (carburation), avec abonnement de citerne, télémétrie, maintenance des bouteilles et taxe (TICPE). N\'entre pas : bouteille rendue vide (consigne) ; détendeur (quincaillerie) ; livraison facturée à part (frais de port).'],
		self::EAU => ['Eau', 'Facture d\'eau du réseau, d\'un syndicat ou d\'une association d\'irrigation : abonnement, consommation, redevances.'],
		self::CARBURANT_POMPE => ['Carburant à la pompe', 'Gazole, essence ou recharge électrique payés à la station pour un véhicule. N\'entre pas : GNR ou fioul livrés en cuve ; gaz en bouteille (gaz) ; huiles et lave-glace (huiles et lubrifiants).'],
		self::CARBURANT_CUVE => ['GNR et fioul livrés', 'Gazole non routier (GNR) et fioul livrés en cuve par un distributeur d\'énergie. N\'entre pas : huiles et lubrifiants ; surcharge carburant d\'un vendeur (« INDEX GAZOLE » : frais de port).'],
		self::HUILES_LUBRIFIANTS => ['Huiles, lubrifiants et liquides', 'Huiles moteur, de transmission et hydrauliques (CASTROL GTX, Quartz, TRAX), graisse en cartouche pour engin, liquide de refroidissement, AdBlue, lave-glace. N\'entre pas : graisse ou lubrifiant en aérosol multi-usage (quincaillerie) ; GNR et fioul.'],
		self::TELECOM_INTERNET => ['Téléphone, internet et hébergement web', 'Tout ce que vend un opérateur, un hébergeur ou un registraire de noms de domaine (Bouygues, SFR, Keyyo, OVH) : forfaits, box, appels, SMS, données, location de box ou de routeur, noms de domaine et leur transfert, zones DNS, redirections, messagerie (Zimbra, Email Pro), hébergement, serveurs, vRack, adresses IP, support, et leurs remises. Un libellé « account », « plan », « pricing » ou « renewal » chez un hébergeur reste ici. N\'entre pas : application utilisée pour un travail (emailing, paie, comptabilité, information agricole : logiciels) ; banque en ligne (frais bancaires).'],
		self::LOGICIELS => ['Logiciels et services en ligne', 'Abonnement ou licence d\'une application ou d\'une plateforme métier : emailing (Sendinblue), paie (ISAPAYE), plateforme d\'un cabinet comptable, information agricole (Pleinchamp), logiciel de gestion. N\'entre pas : messagerie, nom de domaine, hébergement, serveur (télécom) ; abonnement ou logiciel d\'un terminal de paiement (location) ; banque en ligne (frais bancaires).'],
		self::HONORAIRES_CONSEIL => ['Comptabilité, conseil et honoraires', 'Expert-comptable, centre de gestion, conseil, études d\'ingénieur, accompagnement, prestation d\'une association de développement, avec leurs déplacements facturés et leurs échéances (« Échéance n° 9 / 12 », « Acompte N°1/11 »). N\'entre pas : contrôle réglementaire ou certification (certification et contrôles) ; cotisation d\'adhésion (cotisations) ; formation.'],
		self::CONTROLES_CERTIFICATION => ['Certification et contrôles', 'Certification bio, contrôle réglementaire, vérification périodique d\'une balance, d\'une installation ou d\'un appareil, carnet métrologique, avec leur déplacement et leurs remises (Ecocert, Bureau Veritas, APAVE, vérificateur de pesage). N\'entre pas : conseil (honoraires) ; cotisation à un groupement (cotisations).'],
		self::FORMATION => ['Formation', 'Inscription et coût d\'une formation professionnelle, y compris celle financée par VIVEA. N\'entre pas : déplacement pour s\'y rendre (déplacements).'],
		self::COTISATIONS => ['Cotisations professionnelles', 'Cotisations à un syndicat, une interprofession, un groupement ou une association professionnelle, y compris celles retenues sur une facture d\'animaux (« Interbev / Fond d\'Elevage », « Cot. Interpro. Etendue »). N\'entre pas : cotisation d\'une carte, d\'un compte ou d\'un pack bancaire (frais bancaires) ; cotisation d\'assurance (assurances).'],
		self::ASSURANCES => ['Assurances', 'Primes d\'assurance de l\'activité ou d\'un bien, protection juridique, assistance, assurance des moyens de paiement (Sécuripro, Sécuriplus). N\'entre pas : assurance d\'un prêt ou d\'un financement (assurance d\'un prêt) ; ligne bancaire « Produits d\'assurance non déductibles » (assurance dite non déductible) ; option d\'assurance d\'un colis (envois de colis).'],
		self::ASSURANCE_NON_DEDUCTIBLE => ['Assurance dite non déductible', 'Uniquement la ligne de relevé bancaire « Produits d\'assurance non déductibles du bénéfice imposable » (Crédit Mutuel, CIC) : un contrat dont la ligne ne dit pas s\'il couvre l\'activité ou la personne.'],
		self::ASSURANCE_EMPRUNT => ['Assurance d\'un prêt ou d\'un financement', 'Assurance décès-invalidité ou assurance d\'un prêt, d\'un concours bancaire, d\'un crédit-bail ou d\'un financement, quand le libellé le dit (« ASS.DEC.INV. », « Assurance concours »). N\'entre pas : forfait, pack, abonnement ou cotisation de compte (« CMUT Direct PRO », « FREELANCE CONFORT » : frais bancaires) ; assurance de l\'activité (assurances).'],
		self::FRAIS_BANCAIRES => ['Frais bancaires', 'Frais d\'une banque, d\'un établissement de paiement ou d\'un émetteur de titres-restaurant : tenue de compte, forfaits et packs, cartes, banque en ligne (Cyberplus), virements, remises de chèques, commissions sur encaissements par carte ou titres-restaurant (Swile, Edenred), rejets, oppositions, saisies, mandats, avec leurs rétrocessions et avoirs promotionnels.'],
		self::LOCATION_MATERIEL => ['Location de matériel et de véhicules', 'Location d\'un véhicule, d\'une batterie, d\'une machine ou d\'un terminal de paiement, abonnement ou logiciel d\'un terminal de paiement (Euro-Information, Citelis, « Location TPE »), loyer et services d\'un véhicule, véhicule de remplacement. N\'entre pas : location d\'une terre ou d\'un bâtiment (fermages et loyers) ; location d\'une box internet (télécom).'],
		self::FERMAGE_LOYERS => ['Fermages et loyers', 'Fermage, loyer de terres, de bâtiments ou d\'un local. N\'entre pas : taxe foncière ou charges refacturées par le propriétaire (charges locatives).'],
		self::CHARGES_LOCATIVES => ['Taxe foncière et charges refacturées', 'Taxe foncière, charges et frais que le propriétaire refacture à son locataire ou à son fermier (« Refacturation de la taxe foncière »).'],
		self::TRAVAUX_ENTREPRISE => ['Travaux faits par une entreprise', 'Travaux réalisés par une entreprise sur un terrain ou un bâtiment, fourniture et pose comprises : terrassement, bassin, tranchée, réseaux enterrés, maçonnerie, charpente, couverture, électricité ou plomberie d\'un bâtiment. N\'entre pas : réparation d\'un véhicule ou d\'une machine (réparations) ; matériaux achetés sans pose (matériaux).'],
		self::FRAIS_PORT => ['Frais de port sur achats', 'Livraison, transport, retrait, logistique, emballage d\'expédition ou surcharge carburant facturés par le vendeur sur ce qu\'il vous livre (« GLS - Livraison à Domicile » chez un marchand, « Frais de port », « INDEX GAZOLE », « RETRAIT LOCKER »). N\'entre pas : envoi de vos propres colis facturé par un transporteur (envois de colis).'],
		self::ENVOIS_COLIS => ['Envoi de colis et courrier', 'Affranchissement et envoi de vos colis et courriers facturés par La Poste, Colissimo, Mondial Relay, Chronopost, FedEx, avec leurs suppléments, leur option d\'assurance, leurs emballages et leurs remises. N\'entre pas : livraison facturée par un marchand sur un achat (frais de port) ; recharge d\'un compte prépayé (acompte) ; indemnisation d\'un colis perdu (indemnité reçue).'],
		self::DEPLACEMENTS => ['Péages et déplacements', 'Péages, parkings, billets de train ou d\'avion, hôtel, frais de déplacement de l\'équipe. N\'entre pas : déplacement facturé par un prestataire avec sa prestation (nature de la prestation).'],
		self::COMMUNICATION => ['Publicité et communication', 'Publicité, gestion des réseaux sociaux, rédaction de contenu, impressions publicitaires, catalogues, objets promotionnels et goodies. N\'entre pas : fournitures de bureau.'],
		self::ACOMPTE => ['Acompte versé ou repris', 'Versement d\'acompte à la commande, sa reprise sur la facture finale (ligne négative « Reprise Acompte »), recharge d\'un crédit prépayé chez un fournisseur (« Recharge Montant Libre »). N\'entre pas : mensualité d\'un échéancier (« Acompte sur mensualité », « Acompte N°1/11 », « Échéance n° ») : elle suit la nature du service qu\'elle paie.'],
		self::CONSIGNE => ['Consigne', 'Consigne d\'un emballage ou d\'un matériel à rendre (bouteille de gaz dont le libellé dit « Vide », palette consignée) et son remboursement.'],
		self::PARTS_SOCIALES => ['Parts sociales', 'Souscription de parts sociales ou de capital d\'une coopérative, d\'une CUMA ou d\'une banque mutualiste (« Capital », « Parts sociales »).'],
		self::INDEMNITE_RECUE => ['Indemnité reçue', 'Indemnisation reçue d\'un transporteur ou d\'un fournisseur pour un colis perdu, un retard ou un dommage (« Indemnisation 50 € »).'],
		self::ACHAT_PERSONNEL => ['Achat personnel', 'Article sans usage plausible dans une exploitation, une boutique ou une association : vêtement de ville ou d\'enfant, article pour bébé, literie, jouet et jeu, cosmétique et soin du corps. N\'entre pas : vêtement de travail (vêtements et protections) ; hygiène des locaux ou des mains (produits d\'entretien) ; article d\'artisan revendu (produits d\'autres producteurs).'],
		self::AUTRE_A_CLASSER => ['Autre, à classer', 'Dernier recours : ligne sans article lisible dont le vendeur ne dit rien non plus (« 0-1 », « 1-2 », un code seul), code de magasin illisible (« CHLORMAT - 24K », « CAF PDR SAV E »), retenue sans objet (« PRELEVEMENT »).'],
	];

	/**
	 * Les comptes de chaque nature dans les trois plans. Le premier est celui que la ligne propose, NULL
	 * quand aucun ne s'impose ; les suivants se proposent à côté, à cliquer. Une nature à un seul compte
	 * le propose, une nature sans aucun compte laisse la ligne à vérifier.
	 *
	 * Sans compte proposé, chaque compte de la nature se choisit en connaissance de cause : le café de
	 * l'équipe et celui des visiteurs vont à deux comptes (R9), et une serre est une charge, une
	 * installation sur son sol ou sur le sol d'autrui selon ce qu'elle est.
	 */
	const ACCOUNTS = [
		self::SEMENCES_PLANTS => [['60112'], ['601'], ['601']],
		self::ENGRAIS_AMENDEMENTS => [['60111'], ['601'], ['601']],
		self::PROTECTION_CULTURES => [['60113'], ['601'], ['601']],
		self::ALIMENTS_ANIMAUX => [['60114'], ['601'], ['601']],
		self::PRODUITS_VETERINAIRES => [['60115'], ['601'], ['601']],
		self::HONORAIRES_VETERINAIRES => [['6225'], ['6226'], ['6226']],
		// La destination inconnue vaut destination à la vente : « Les biens dont la destination est
		// indéterminée à l'entrée dans le patrimoine de l'entité sont enregistrés comme s'il s'agissait de
		// biens destinés à être vendus » (PCG art. 1221-60). Le compte d'un reproducteur dépend de son âge,
		// et au bénéfice agricole réel seuls les équidés et bovidés de trait ou exclusivement reproducteurs
		// s'immobilisent (BOI-BA-BASE-20-10-20 § 200 et 210) : il se saisit, rien ne le propose
		self::ANIMAUX => [['60117', '607'], ['601', '607'], ['601', '607']],
		self::PRODUITS_PRODUCTEURS => [['607', '60228', '60225'], ['607', '601', '6068'], ['607', '601', '6068']],
		self::REPAS_BOISSONS => [[NULL, '60225', '6257'], [NULL, '6068', '6257'], [NULL, '6068', '6257']],
		self::EMBALLAGES => [['6026'], ['6026'], ['6026']],
		self::FOURNITURES_CULTURE => [['6063'], ['6063'], ['6063']],
		self::PETIT_OUTILLAGE => [['6063'], ['6063'], ['6063']],
		self::MATERIEL_MACHINES => [['6063'], ['6063'], ['6063']],
		self::SERRES_INSTALLATIONS => [[NULL, '6063', '2151', '2152'], [NULL, '6063', '21511', '21514'], [NULL, '6063', '215']],
		// Le matériel de transport est exclu de la tolérance des biens de faible valeur
		// (BOI-BIC-CHG-20-30-10 § 20) : il s'immobilise toujours
		self::VEHICULES => [['2182'], ['2182'], ['2182']],
		self::MOBILIER => [['6063'], ['6063'], ['6063']],
		self::MATERIEL_INFORMATIQUE => [['6063'], ['6063'], ['6063']],
		self::PIECES_DETACHEES => [['6063'], ['6063'], ['6063']],
		self::REPARATION_ENTRETIEN => [['6155'], ['6155'], ['6155']],
		self::QUINCAILLERIE => [['6063'], ['6063'], ['6063']],
		// Pour un terrain, le 212 (PCG art. 1212-21) ; pour un bâtiment, l'agencement, l'extension ou la
		// construction encore inachevée (PCG art. 1212-23). Le sol d'autrui (214) se saisit
		self::MATERIAUX_CONSTRUCTION => [['6063', '2121', '2135', '2131', '231'], ['6063', '212', '2135', '2131', '231'], ['6063', '212', '2135', '2131', '231']],
		self::VETEMENTS_PROTECTION => [['6063'], ['6063'], ['6063']],
		self::PRODUITS_ENTRETIEN => [['6063'], ['6063'], ['6063']],
		self::FOURNITURES_BUREAU => [['6064'], ['6064'], ['6064']],
		self::ELECTRICITE => [['60613'], ['6061'], ['60612']],
		self::GAZ => [['60612'], ['6061'], ['60613']],
		self::EAU => [['60611', '60615'], ['6061'], ['60611']],
		self::CARBURANT_POMPE => [['60614'], ['6061'], ['6061']],
		self::CARBURANT_CUVE => [['602211'], ['60221'], ['60221']],
		self::HUILES_LUBRIFIANTS => [['60614'], ['6022'], ['6022']],
		self::TELECOM_INTERNET => [['626'], ['626'], ['626']],
		self::LOGICIELS => [['651'], ['6511'], ['6511']],
		self::HONORAIRES_CONSEIL => [['6226'], ['6226'], ['6226']],
		self::CONTROLES_CERTIFICATION => [['6226'], ['6226'], ['6226']],
		self::FORMATION => [['6185'], ['6185'], ['6185']],
		self::COTISATIONS => [['6286', '6281', '6284'], ['6281'], ['6281']],
		self::ASSURANCES => [['616'], ['616'], ['616']],
		// Le 108 se retire pour une société déclarée (`getAccountsByLegalCategory()`)
		self::ASSURANCE_NON_DEDUCTIBLE => [[NULL, '616', '108'], [NULL, '616', '108'], [NULL, '616']],
		self::ASSURANCE_EMPRUNT => [['6168'], ['616'], ['616']],
		self::FRAIS_BANCAIRES => [['627'], ['627'], ['627']],
		self::LOCATION_MATERIEL => [['6132', '6122'], ['6135', '6122'], ['6135', '6122']],
		self::FERMAGE_LOYERS => [['6131'], ['6132'], ['6132']],
		self::CHARGES_LOCATIVES => [['6141'], ['614'], ['614']],
		self::TRAVAUX_ENTREPRISE => [['6152', '2121', '2135', '2131', '231'], ['6152', '212', '2135', '2131', '231'], ['6152', '212', '2135', '2131', '231']],
		self::FRAIS_PORT => [['6241'], ['6241'], ['6241']],
		self::ENVOIS_COLIS => [['626', '6242'], ['626', '6242'], ['626', '6242']],
		self::DEPLACEMENTS => [['6251'], ['6251'], ['6251']],
		self::COMMUNICATION => [['623'], ['623'], ['623']],
		self::ACOMPTE => [['409'], ['409'], ['4091']],
		self::CONSIGNE => [['4096'], ['4096'], [NULL]],
		self::PARTS_SOCIALES => [['271'], ['271'], ['271']],
		self::INDEMNITE_RECUE => [[NULL], [NULL], [NULL]],
		// Selon la forme juridique (`getAccountsByLegalCategory()`)
		self::ACHAT_PERSONNEL => [['108'], ['108'], [NULL]],
		self::AUTRE_A_CLASSER => [[NULL], [NULL], [NULL]],
	];

	/**
	 * Le compte d'immobilisation d'une nature dont un bien peut passer le seuil des biens de faible valeur,
	 * à l'unité ou en ensemble (BOI-BIC-CHG-20-30-10 § 20 et § 30). Au-delà, l'immobilisation et la charge
	 * se proposent toutes deux, aucune d'office : la durée d'utilisation décide, et personne ne doit
	 * trancher sans l'avoir lue (PCG art. 211-6).
	 */
	const ASSET_ACCOUNTS = [
		self::PETIT_OUTILLAGE => ['2155', '2155', '2155'],
		self::MATERIEL_MACHINES => ['2154', '2154', '2154'],
		self::MOBILIER => ['2184', '2184', '2184'],
		self::MATERIEL_INFORMATIQUE => ['2183', '2183', '2183'],
		self::LOGICIELS => ['205', '205', '205'],
	];

	/**
	 * Les natures de frais qu'une facture peut porter avec un bien, et qui entrent dans sa valeur quand ils lui
	 * sont directement attribuables (PCG art. 213-8) : le transport et l'installation.
	 */
	const ASSET_COSTS = [
		self::FRAIS_PORT,
		self::TRAVAUX_ENTREPRISE,
	];

	// Les comptes que des réponses en désaccord mettent à cliquer ensemble, au-delà desquels la ligne ne
	// porte plus que son champ
	const DISAGREEMENT_MAXIMUM = 3;

	public static function exists(string $nature): bool {
		return array_key_exists($nature, self::ACCOUNTS);
	}

	/**
	 * Le compte que chaque nature propose dans le plan, celui que la veille affiche à côté d'elle, NULL
	 * quand la nature n'en propose aucun d'office.
	 *
	 * @return array<string, ?string> par nature, son compte
	 */
	public static function getTableAccounts(string $plan): array {

		$accounts = [];

		foreach(self::ACCOUNTS as $nature => $accountsByPlan) {
			$accounts[$nature] = self::readPlan($accountsByPlan, $plan)[0];
		}

		return $accounts;

	}

	/**
	 * Les comptes que proposent les natures dont le nom ou la définition contient le mot, chacun avec la
	 * première nature qui l'a trouvé. La définition se lit jusqu'à « N'entre pas », ce qui suit nommant ce
	 * que la nature ne reçoit pas. La dernière nature, qui ne reçoit que ce qu'aucune autre ne prend, n'a
	 * pas de mot à elle.
	 *
	 * @return array<string, string> par compte, sa nature
	 */
	public static function getAccountsByWord(string $word, string $plan, ?int $legalCategory): array {

		$word = toFqn($word, ' ');

		if(mb_strlen($word) < 3) {
			return [];
		}

		$accounts = [];

		foreach(self::DEFINITIONS as $nature => [$name, $definition]) {

			if($nature === self::AUTRE_A_CLASSER) {
				continue;
			}

			$definition = explode('N\'entre pas', $definition)[0];

			if(str_contains(toFqn($name.' '.$definition, ' '), $word) === FALSE) {
				continue;
			}

			foreach(self::getAccounts($nature, $plan, $legalCategory) as $account) {
				$accounts[$account] ??= $nature;
			}

		}

		return $accounts;

	}

	/**
	 * Tous les comptes qu'une nature peut proposer dans le plan, immobilisation comprise : un compte choisi
	 * parmi eux suit la nature, un compte choisi hors d'eux devient celui de la structure pour la nature (R18).
	 *
	 * @return string[]
	 */
	public static function getAccounts(string $nature, string $plan, ?int $legalCategory): array {

		$accounts = self::getAccountsByLegalCategory($nature, $plan, $legalCategory);

		if(array_key_exists($nature, self::ASSET_ACCOUNTS)) {
			$accounts[] = self::readPlan(self::ASSET_ACCOUNTS[$nature], $plan);
		}

		return array_values(array_unique(array_filter($accounts, fn(?string $account) => $account !== NULL)));

	}

	/**
	 * La proposition de chaque ligne d'achat des factures de l'écran, par id de ligne : la nature, d'où
	 * elle vient, le compte qu'elle propose et ceux qu'elle met à côté.
	 *
	 * Une lecture par table pour tout l'écran : les articles du dictionnaire par les couples des factures,
	 * puis ce que la structure a retenu, borné à elle. Les couples se lisent sur les lignes déjà chargées
	 * dans la base de la structure, jamais par une jointure avec la base commune.
	 *
	 * Rien ne s'écrit : la proposition se calcule à chaque lecture, et un article reclassé ou une table
	 * corrigée changent l'écran sans reprise.
	 *
	 * @param $eFinancialYear l'exercice des factures, dont le plan et la forme juridique décident des comptes
	 * @param $cInvoicing les factures de l'écran, avec leur rôle, leur vendeur et toutes leurs lignes
	 * @param $opened les comptes ouverts de la structure, `[class => TRUE]`
	 * @return array<int, array> la proposition de chaque ligne, par id de ligne
	 */
	public static function getProposals(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cInvoicing, array $opened): array {

		$eFinancialYear->expects(['plan', 'legalCategory']);

		$couples = [];

		foreach($cInvoicing as $eInvoicing) {
			$couples += self::getCouples($eInvoicing);
		}

		if($couples === []) {
			return [];
		}

		$natures = self::getNatures($eStructure, $couples);
		$accounts = self::getStructureAccounts($eStructure);

		$proposals = [];

		foreach($cInvoicing as $eInvoicing) {

			$sets = self::getSets($eInvoicing, $couples, $natures);

			foreach($eInvoicing['cLine'] as $eLine) {

				if(array_key_exists($eLine['id'], $couples) === FALSE) {
					continue;
				}

				$proposals[$eLine['id']] = self::getProposal(
					$natures[$couples[$eLine['id']]],
					$eInvoicing,
					$eLine,
					$eFinancialYear['plan'],
					$eFinancialYear['legalCategory'],
					$sets,
					$accounts,
					$opened
				);

			}

			self::applyAssetCosts($eInvoicing, $proposals);

		}

		return $proposals;

	}

	/**
	 * Une ligne de frais d'une facture qui porte un bien, ou une ligne qui peut le devenir, fait un rang à
	 * elle : sa part dans la valeur du bien est propre à sa facture (PCG art. 213-8), et le rang qui la
	 * fondrait avec les frais d'une autre facture du même fournisseur n'aurait aucune ligne où l'écrire.
	 * Une ligne qui peut devenir un bien suffit, pour que le rang ne se scinde pas sous l'utilisateur au
	 * moment où il choisit l'immobilisation de la ligne voisine.
	 */
	private static function applyAssetCosts(\invoicing\Invoicing $eInvoicing, array &$proposals): void {

		$assets = [];

		foreach($eInvoicing['cLine'] as $eLine) {

			// Une ligne de groupe classée en immobilisation n'est pas un bien : aucun frais ne s'y répartit (`LineShareLib::isAssetOf()`)
			if($eLine->isAccountable() === FALSE) {
				continue;
			}

			$proposal = $proposals[$eLine['id']] ?? NULL;

			if(
				($eLine['accountNumber'] !== NULL and \asset\AssetLib::isAsset($eLine['accountNumber'])) or
				($proposal !== NULL and self::canBecomeAsset($proposal))
			) {
				$assets[$eLine['id']] = TRUE;
			}

		}

		if($assets === []) {
			return;
		}

		// Un frais ne porte que sur un autre bien que lui-même (`LineShareLib::isAssetOf()`) : une ligne de
		// travaux qui peut devenir un bien n'est pas, à elle seule, le frais d'un bien de sa facture
		foreach($eInvoicing['cLine'] as $eLine) {

			$proposal = $proposals[$eLine['id']] ?? NULL;

			if(
				$proposal !== NULL and
				in_array($proposal['nature'], self::ASSET_COSTS, TRUE) and
				array_diff_key($assets, [$eLine['id'] => TRUE]) !== []
			) {
				$proposals[$eLine['id']]['split'] = TRUE;
			}

		}

	}

	/**
	 * Une ligne peut devenir un bien quand son compte proposé en est un, que son choix oppose une charge et
	 * une immobilisation, ou que rien ne s'écrit d'office et qu'une immobilisation se clique : un véhicule
	 * sous les modèles n'a que la sienne à cliquer.
	 */
	private static function canBecomeAsset(array $proposal): bool {

		if($proposal['asset']) {
			return TRUE;
		}

		if($proposal['accountNumber'] !== '') {
			return \asset\AssetLib::isAsset($proposal['accountNumber']);
		}

		foreach($proposal['accountNumbers'] as $accountNumber) {

			if(\asset\AssetLib::isAsset($accountNumber)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/** Le couple de chaque ligne de la facture qui en a un, par id de ligne. Une ligne de groupe n'en a pas (`Line::isAccountable()`). */
	private static function getCouples(\invoicing\Invoicing $eInvoicing): array {

		$couples = [];

		foreach($eInvoicing['cLine'] as $eLine) {

			if($eLine->isAccountable() === FALSE) {
				continue;
			}

			$couple = self::getCouple($eInvoicing, $eLine);

			if($couple !== NULL) {
				$couples[$eLine['id']] = $couple;
			}

		}

		return $couples;

	}

	/** Le compte que la structure a choisi pour chaque nature (R18). */
	private static function getStructureAccounts(\structure\Structure $eStructure): array {

		$accounts = [];

		foreach(NatureAccount::model()
			->select(['nature', 'accountNumber'])
			->whereStructure($eStructure)
			->getCollection() as $eNatureAccount) {
			$accounts[$eNatureAccount['nature']] = $eNatureAccount['accountNumber'];
		}

		return $accounts;

	}

	/**
	 * Les groupes de la facture, par nature : les lignes encore sans compte d'une nature qui
	 * s'immobilise, dont aucune ne passe le seuil seule et dont la somme le passe. Le seuil se lit alors sur
	 * le prix global des éléments qui composent un même bien (BOI-BIC-CHG-20-30-10 § 30). Une unité qui le
	 * passe forme le bien à elle seule, et les lignes plus petites qui l'accompagnent gardent leur compte
	 * de charge.
	 *
	 * Le groupe ne traverse jamais deux factures, et rien ne le stocke : une ligne qui reçoit un compte en
	 * sort, et le groupe se recompte sur celles qui restent.
	 *
	 * @return array<string, array{key: string, amount: float, lines: int[]}> par nature
	 */
	private static function getSets(\invoicing\Invoicing $eInvoicing, array $couples, array $natures): array {

		$lines = [];

		foreach($eInvoicing['cLine'] as $eLine) {

			if(
				array_key_exists($eLine['id'], $couples) === FALSE or
				$eLine['accountNumber'] or
				$eLine->isZero()
			) {
				continue;
			}

			$nature = $natures[$couples[$eLine['id']]]['nature'];

			if($nature !== NULL and array_key_exists($nature, self::ASSET_ACCOUNTS)) {
				$lines[$nature][$eLine['id']] = $eLine;
			}

		}

		$sets = [];

		foreach($lines as $nature => $linesNature) {

			if(self::isOneAsset($linesNature)) {
				$sets[$nature] = [
					'key' => $eInvoicing['id'].'|'.$nature,
					'amount' => round(array_sum(array_map(fn(\invoicing\Line $eLine) => (float)$eLine['netPriceExcludingVat'], $linesNature)), 2),
					'lines' => array_keys($linesNature),
				];
			}

		}

		return $sets;

	}

	/**
	 * Des lignes d'une même nature et d'une même facture forment un seul bien quand aucune ne passe le
	 * seuil seule et que leur somme le passe. L'étape des comptes les propose ainsi en groupe
	 * (`getSets()`), et la génération des écritures les reconnaît de même pour ne leur en donner qu'une
	 * (`preaccounting\RatioTransactionLib::getAssets()`).
	 *
	 * @param \invoicing\Line[] $lines
	 */
	public static function isOneAsset(array $lines): bool {

		$amount = 0.0;
		$exceeds = FALSE;

		foreach($lines as $eLine) {
			$amount += (float)$eLine['netPriceExcludingVat'];
			$exceeds = ($exceeds or self::exceeds(self::getUnitPrice($eLine)));
		}

		return (
			count($lines) >= 2 and
			$exceeds === FALSE and
			self::exceeds($amount)
		);

	}

	/**
	 * La clé `siren|itemKey` d'une ligne d'achat, formée comme le dictionnaire l'a enregistrée
	 * (`DictionaryItemLib::prepareByInvoicing()`), ou NULL quand la ligne n'y est pas : une facture dont la
	 * structure n'est pas l'acheteur, un vendeur sans SIREN, un vendeur ou un libellé hors des bornes du
	 * schéma. Une ligne sans couple n'a ni proposition ni apprentissage.
	 */
	public static function getCouple(\invoicing\Invoicing $eInvoicing, \invoicing\Line $eLine): ?string {

		if(
			$eInvoicing->isBuyer() === FALSE or
			$eInvoicing['seller']->empty() or
			$eInvoicing['seller']['siren'] === NULL
		) {
			return NULL;
		}

		[$sirenMin, $sirenMax] = DictionaryItem::model()->getPropertyRange('siren');
		[$itemKeyMin, $itemKeyMax] = DictionaryItem::model()->getPropertyRange('itemKey');

		$siren = DictionaryItemLib::getSiren($eInvoicing['seller']['siren']);
		$itemKey = DictionaryItemLib::getItemKey($eLine['name']);

		if(
			strlen($siren) < $sirenMin or strlen($siren) > $sirenMax or
			strlen($itemKey) < $itemKeyMin or strlen($itemKey) > $itemKeyMax
		) {
			return NULL;
		}

		return $siren.'|'.$itemKey;

	}

	/**
	 * La nature de chaque couple, cherchée dans l'ordre : celle que la structure a retenue pour l'article
	 * (R15), celle que l'équipe a tranchée (R32), celle du parc (R17), puis celle que proposent les réponses
	 * des modèles (`ReaderLib::arbitrate()`), qui peuvent aussi laisser plusieurs natures à vérifier. Un article
	 * qu'aucun modèle n'a encore classé attend.
	 *
	 * Une nature retirée par l'équipe ne vient plus du parc, et la structure qui l'avait retenue elle-même la
	 * garde : le retrait corrige le parc, pas le choix d'une structure.
	 *
	 * L'apprentissage la relit avant d'écrire (`LineLib::learnNature()`) : ce que l'écran montrait au moment
	 * du geste est ce que l'historique compare au choix.
	 *
	 * @param $couples le couple `siren|itemKey` de chaque ligne
	 * @return array<string, array{nature: ?string, origin: ?string, natures: string[], retained: bool, proposed: string[], classified: bool, eDictionaryItem: DictionaryItem}>
	 */
	public static function getNatures(\structure\Structure $eStructure, array $couples): array {

		$sirens = [];
		$itemKeys = [];

		foreach(array_unique($couples) as $couple) {

			[$siren, $itemKey] = explode('|', $couple, 2);

			$sirens[$siren] = TRUE;
			$itemKeys[$itemKey] = TRUE;

		}

		// Les deux listes bornent un sur-ensemble des couples, que la clé ramène ensuite au couple exact :
		// l'index unique (siren, itemKey, direction) sert la lecture
		$cDictionaryItem = DictionaryItem::model()
			->select(['id', 'siren', 'itemKey', 'status', 'ranking', 'natureShared', 'natureDecided', 'natureRemoved'])
			->whereSiren('IN', array_keys($sirens))
			->whereItemKey('IN', array_keys($itemKeys))
			->whereDirection(DictionaryItem::IN)
			->getCollection();

		$items = [];

		foreach($cDictionaryItem as $eDictionaryItem) {
			$items[$eDictionaryItem['siren'].'|'.$eDictionaryItem['itemKey']] = $eDictionaryItem;
		}

		$retained = [];

		if($cDictionaryItem->notEmpty()) {

			foreach(DictionaryItemStructure::model()
				->select(['item', 'nature'])
				->whereStructure($eStructure)
				->whereItem('IN', $cDictionaryItem)
				->getCollection() as $eDictionaryItemStructure) {
				$retained[$eDictionaryItemStructure['item']['id']] = $eDictionaryItemStructure['nature'];
			}

		}

		$natures = [];

		foreach(array_unique($couples) as $couple) {

			$eDictionaryItem = $items[$couple] ?? new DictionaryItem();

			$natures[$couple] = self::getNature($eDictionaryItem, $retained) + ['eDictionaryItem' => $eDictionaryItem];

		}

		return $natures;

	}

	/** Ce que le parc ou les modèles proposent pour l'article à une structure qui n'a rien retenu, et d'où cela vient. */
	public static function getProposed(DictionaryItem $eDictionaryItem): array {

		return self::getNature($eDictionaryItem, []);

	}

	private static function getNature(DictionaryItem $eDictionaryItem, array $retained): array {

		$nature = [
			'nature' => NULL,
			'origin' => NULL,
			'natures' => [],
			'retained' => FALSE,
			'proposed' => [],
			'classified' => FALSE,
		];

		if($eDictionaryItem->empty()) {
			return $nature;
		}

		$nature['classified'] = in_array($eDictionaryItem['status'], [DictionaryItem::CLASSIFIED, DictionaryItem::DISAGREED], TRUE);

		// Ce que le parc ou les modèles proposeraient sans ce choix, une nature ou plusieurs en désaccord : c'est
		// vers elles que la structure revient
		if(isset($retained[$eDictionaryItem['id']])) {

			$proposed = self::getNature($eDictionaryItem, []);

			return [
				'nature' => $retained[$eDictionaryItem['id']],
				'origin' => self::LOCAL,
				'retained' => TRUE,
				'proposed' => ($proposed['nature'] !== NULL) ? [$proposed['nature']] : $proposed['natures'],
			] + $nature;

		}

		// La décision de l'équipe passe avant le parc, même formé après elle (R37) : un parc qui diverge se
		// signale à l'équipe, il ne défait pas sa décision
		if($eDictionaryItem['natureDecided'] !== NULL) {
			return ['nature' => $eDictionaryItem['natureDecided'], 'origin' => self::DECIDED] + $nature;
		}

		$removed = $eDictionaryItem['natureRemoved'];

		if($eDictionaryItem['natureShared'] !== NULL and $eDictionaryItem['natureShared'] !== $removed) {
			return ['nature' => $eDictionaryItem['natureShared'], 'origin' => self::SHARED] + $nature;
		}

		$arbitrated = ReaderLib::arbitrate($eDictionaryItem);

		if($arbitrated['nature'] !== NULL) {
			return ['nature' => $arbitrated['nature'], 'origin' => self::MODELS] + $nature;
		}

		return ['natures' => $arbitrated['natures']] + $nature;

	}

	/**
	 * Ce qu'une ligne propose : un compte à accepter, d'autres à cliquer à côté, ou seulement des comptes à
	 * cliquer quand aucun ne s'impose. Une ligne dont la nature reste à vérifier ou n'est pas encore connue
	 * n'en propose aucun. Une ligne d'un groupe propose ce que propose son groupe, sur son total.
	 *
	 * Seul un choix de la structure écrit un compte d'office : la nature qu'elle a retenue pour l'article, ou
	 * le compte qu'elle a choisi pour la nature (R18). Une nature que le parc, l'équipe ou les modèles ont
	 * donnée à l'article met ses comptes à cliquer, et ne vaut pas qu'on l'accepte sans la regarder.
	 *
	 * Des réponses en désaccord mettent à cliquer les comptes de leurs natures, aucun d'office, même
	 * quand un seul leur est commun, et au-delà de `DISAGREEMENT_MAXIMUM` comptes la ligne n'a plus que son
	 * champ.
	 *
	 * @param $sets les groupes de la facture, par nature (`getSets()`)
	 */
	private static function getProposal(array $nature, \invoicing\Invoicing $eInvoicing, \invoicing\Line $eLine, string $plan, ?int $legalCategory, array $sets, array $accounts, array $opened): array {

		$proposal = [
			'nature' => $nature['nature'],
			'natureOrigin' => $nature['origin'],
			'natures' => $nature['natures'],
			'retained' => $nature['retained'],
			// Sous une nature retenue par la structure, celles que le parc ou les modèles proposeraient
			'proposed' => $nature['proposed'],
			// Un article que les modèles n'ont pas encore classé attend, un article classé sans nature sûre
			// se vérifie
			'classified' => $nature['classified'],
			// Un compte qui dépend du montant de la ligne fait d'elle un rang à elle
			'split' => FALSE,
			'set' => NULL,
			'setAmount' => NULL,
			'setLines' => [],
			// Sur une ligne d'un groupe, ce qu'elle proposerait seule, et qu'elle reprend quand on l'en sort
			'alone' => NULL,
			'accountNumber' => '',
			'accountNumbers' => [],
			// Le choix oppose une charge et une immobilisation
			'asset' => FALSE,
		];

		if($nature['nature'] === NULL) {

			if($nature['natures'] !== []) {
				self::applyDisagreement($proposal, $nature['natures'], $plan, $legalCategory, self::getUnitPrice($eLine), $opened);
			}

			return $proposal;

		}

		$set = $sets[$nature['nature']] ?? NULL;

		$amount = self::getUnitPrice($eLine);
		$prefill = ($nature['origin'] === self::LOCAL);

		if($set !== NULL and in_array($eLine['id'], $set['lines'], TRUE)) {

			$proposal['set'] = $set['key'];
			$proposal['setAmount'] = $set['amount'];
			$proposal['setLines'] = $set['lines'];

			$alone = self::getChoiceByAmount($nature['nature'], $plan, $legalCategory, $amount, $accounts, $opened, $prefill);
			$proposal['alone'] = ['accountNumber' => $alone['accountNumber'], 'accountNumbers' => $alone['accountNumbers'], 'asset' => $alone['asset']];

			$amount = $set['amount'];

		}

		$proposal['split'] = (array_key_exists($nature['nature'], self::ASSET_ACCOUNTS) and self::exceeds($amount));

		return array_merge($proposal, self::getChoiceByAmount($nature['nature'], $plan, $legalCategory, $amount, $accounts, $opened, $prefill));

	}

	/**
	 * Le compte proposé et ceux à cliquer pour un montant, parmi les comptes ouverts. Le compte qu'une
	 * structure a choisi pour une nature (R18) passe avant celui de la table et s'écrit d'office, quelle que
	 * soit l'origine de la nature, sauf au-delà du seuil : c'est alors le montant qui décide, et un compte de
	 * charge choisi sur un petit achat ne vaut pas pour un bien qui s'immobilise.
	 *
	 * @param $prefill la nature est celle que la structure a retenue, et son compte s'écrit d'office ;
	 * sinon il passe en tête des comptes à cliquer
	 * @return array{accountNumber: string, accountNumbers: string[], asset: bool}
	 */
	private static function getChoiceByAmount(string $nature, string $plan, ?int $legalCategory, float $amount, array $accounts, array $opened, bool $prefill): array {

		$choice = self::getChoice($nature, $plan, $legalCategory, $amount);

		if(
			(array_key_exists($nature, self::ASSET_ACCOUNTS) and self::exceeds($amount)) === FALSE and
			isset($accounts[$nature])
		) {
			return self::applyOpened(self::applyStructureAccount($choice, $accounts[$nature]), $opened);
		}

		$choice = self::applyOpened($choice, $opened);

		return $prefill ? $choice : self::applyClickable($choice);

	}

	/**
	 * Le compte d'office passe en tête des comptes à cliquer. Le choix oppose alors une charge et une
	 * immobilisation quand la liste porte les deux, comme pour une nature qui ne propose rien d'office
	 * (`getChoice()`) : un véhicule, qui n'a que son immobilisation, n'a rien à opposer.
	 */
	private static function applyClickable(array $choice): array {

		$accountNumbers = $choice['accountNumbers'];

		if($choice['accountNumber'] !== '') {
			$accountNumbers = array_values(array_unique([$choice['accountNumber'], ...$accountNumbers]));
		}

		$charges = array_filter($accountNumbers, fn(string $account) => self::hasAssetAccount([$account]) === FALSE);

		return [
			'accountNumber' => '',
			'accountNumbers' => $accountNumbers,
			'asset' => ($choice['asset'] or (self::hasAssetAccount($accountNumbers) and $charges !== [])),
		];

	}

	/**
	 * Le compte qu'une nature propose pour un montant, et ceux qu'elle met à côté. Au-delà du seuil, une
	 * nature qui s'immobilise ne propose plus rien d'office : l'immobilisation et la charge se cliquent.
	 *
	 * @param $amount le prix unitaire HT de la ligne, ou le total de son groupe
	 * @return array{accountNumber: ?string, accountNumbers: string[], asset: bool}
	 */
	public static function getChoice(string $nature, string $plan, ?int $legalCategory, float $amount): array {

		$accounts = self::getAccountsByLegalCategory($nature, $plan, $legalCategory);

		if(array_key_exists($nature, self::ASSET_ACCOUNTS) and self::exceeds($amount)) {

			return [
				'accountNumber' => NULL,
				'accountNumbers' => array_values(array_unique(array_filter([self::readPlan(self::ASSET_ACCOUNTS[$nature], $plan), ...$accounts]))),
				'asset' => TRUE,
			];

		}

		$accountNumber = array_shift($accounts);

		return [
			'accountNumber' => $accountNumber,
			'accountNumbers' => array_values(array_filter($accounts)),
			// Une serre se cliquera parmi la charge et ses deux installations
			'asset' => ($accountNumber === NULL and self::hasAssetAccount($accounts)),
		];

	}

	/**
	 * Les comptes de la nature dans le plan, le premier proposé ou NULL, selon la forme juridique quand
	 * elle décide : celle de l'exercice où l'achat s'écrit, qui peut ne plus être celle de la structure. Le compte courant de l'exploitant (108) n'existe que pour un exploitant individuel : une
	 * société n'a pas de compte proposé pour un achat personnel, y débiter le compte courant de l'associé
	 * lui ferait consentir un découvert, interdit en SARL et en EURL à peine de nullité
	 * (code de commerce, art. L223-21). Une forme juridique inconnue laisse le 108 à cliquer.
	 *
	 * @return array<int, ?string>
	 */
	private static function getAccountsByLegalCategory(string $nature, string $plan, ?int $legalCategory): array {

		$accounts = self::readPlan(self::ACCOUNTS[$nature], $plan);

		if($nature !== self::ACHAT_PERSONNEL and $nature !== self::ASSURANCE_NON_DEDUCTIBLE) {
			return $accounts;
		}

		$isIndividual = ($legalCategory === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);
		$isUnknown = ($legalCategory === NULL or $legalCategory === \structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE);

		if($isIndividual) {
			return $accounts;
		}

		if($nature === self::ASSURANCE_NON_DEDUCTIBLE) {
			return $isUnknown ? $accounts : array_values(array_filter($accounts, fn(?string $account) => $account !== '108'));
		}

		return $isUnknown ? [NULL, ...array_filter($accounts)] : [NULL];

	}

	private static function hasAssetAccount(array $accounts): bool {

		foreach($accounts as $account) {

			if($account !== NULL and str_starts_with($account, (string)\account\AccountSetting::ASSET_GENERAL_CLASS)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/** Le compte de la structure prend la place du compte proposé, et celui-ci passe à côté. */
	private static function applyStructureAccount(array $choice, string $accountNumber): array {

		$accountNumbers = array_filter(
			[$choice['accountNumber'], ...$choice['accountNumbers']],
			fn(?string $account) => ($account !== NULL and $account !== $accountNumber)
		);

		return [
			'accountNumber' => $accountNumber,
			'accountNumbers' => array_values($accountNumbers),
		] + $choice;

	}

	/**
	 * L'union se fait sur ce que chaque nature propose pour le montant de la ligne : au-delà du seuil, une
	 * nature qui s'immobilise apporte son immobilisation. Rien ne s'écrit d'office, même quand un seul compte
	 * reste commun : aucun choix de la structure ne départage les réponses.
	 */
	private static function applyDisagreement(array &$proposal, array $natures, string $plan, ?int $legalCategory, float $amount, array $opened): void {

		$accountNumbers = [];
		$asset = FALSE;
		$split = FALSE;

		foreach($natures as $nature) {

			$choice = self::getChoice($nature, $plan, $legalCategory, $amount);

			$accountNumbers = array_merge($accountNumbers, array_filter([$choice['accountNumber'], ...$choice['accountNumbers']]));
			$asset = ($asset or $choice['asset']);
			$split = ($split or (array_key_exists($nature, self::ASSET_ACCOUNTS) and self::exceeds($amount)));

		}

		$accountNumbers = array_values(array_unique(array_filter($accountNumbers, fn(string $account) => isset($opened[$account]))));

		$proposal['asset'] = $asset;
		$proposal['split'] = $split;

		if(count($accountNumbers) <= self::DISAGREEMENT_MAXIMUM) {
			$proposal['accountNumbers'] = $accountNumbers;
		}

	}

	/**
	 * Un compte que la structure n'a pas ouvert ne se propose pas, ni d'office ni à côté. Aucun repli vers
	 * une classe parente : un compte désactivé est un choix de la structure, et le parent proposé à sa place
	 * s'accepterait avec toutes les propositions sans que personne l'ait regardé.
	 */
	private static function applyOpened(array $choice, array $opened): array {

		$accountNumber = $choice['accountNumber'];

		return [
			'accountNumber' => ($accountNumber !== NULL and isset($opened[$accountNumber])) ? $accountNumber : '',
			'accountNumbers' => array_values(array_filter($choice['accountNumbers'], fn(string $account) => isset($opened[$account]))),
			'asset' => $choice['asset'],
		];

	}

	/**
	 * Le montant net HT de la ligne, remises déduites, par unité : la tolérance des biens de faible valeur
	 * porte sur le prix d'acquisition. Une ligne sans quantité en vaut une.
	 */
	private static function getUnitPrice(\invoicing\Line $eLine): float {

		return (float)$eLine['netPriceExcludingVat'] / (float)($eLine['number'] ?: 1);

	}

	/**
	 * Le seuil est un montant en euros, qui se compare au centime. Le prix unitaire est le quotient du
	 * montant de la ligne par sa quantité : un total au centime réparti entre plusieurs unités laisse
	 * une fraction de centime (1 500,01 € pour trois unités font 500,0033 €), que l'arrondi retire
	 * avant la comparaison.
	 */
	public static function exceeds(float $amount): bool {
		return round($amount, 2) > \account\AccountSetting::ASSET_THRESHOLD;
	}

	/** La valeur du plan dans une table écrite dans l'ordre agricole, général, association. */
	private static function readPlan(array $byPlan, string $plan): mixed {

		[$agricultural, $general, $association] = $byPlan;

		return match($plan) {
			\financialYear\FinancialYear::AGRICULTURAL => $agricultural,
			\financialYear\FinancialYear::GENERAL => $general,
			\financialYear\FinancialYear::ASSOCIATION => $association,
		};

	}

}
?>
