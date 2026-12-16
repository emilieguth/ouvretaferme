<?php
namespace quotation;

class QuotationSetting {

	/**
	 * L'ouverture des relevés de prix.
	 *
	 * Rien d'antérieur n'est proposé à la lecture : ce qui précède cette date a été
	 * calculé sur un référentiel en cours d'écriture et sur des structures qui
	 * n'avaient pas encore saisi, et le publier ferait passer un rodage pour un
	 * relevé.
	 */
	const START = '2026-09-01';

	/**
	 * Durée de validité d'un prix saisi, en mois.
	 *
	 * Il n'y a plus de fenêtre de saisie : un producteur renseigne ses prix quand
	 * il veut, et ils valent ce nombre de mois. Passé ce délai on lui demande de
	 * confirmer, et sans réponse le prix sort des relevés de prix.
	 *
	 * La durée seule ne dit pas qu'un prix est courant, deux garde-fous le disent à
	 * sa place : hors saison une cotation ne se publie pas (`ReferenceLib::isInSeason()`),
	 * et l'ancienneté d'un prix retire des points à la confiance jusqu'au bout de
	 * cette durée (`ReferenceLib::getConfidence()`).
	 */

	const VALIDITY_MONTHS = 6;

	/**
	 * Le nombre de jours dont les relevés de prix publiés sont en retard sur le jour
	 * même.
	 *
	 * Le temps que les saisies du jour se posent, et qu'un producteur qui s'est
	 * trompé le matin ait pu se corriger avant que son prix ne soit figé.
	 */
	const REFERENCE_DELAY = 2;

	/**
	 * La fenêtre de ventes sur laquelle se calcule le prix constaté, en jours.
	 *
	 * Quinze jours glissants seraient le bon réglage : assez pour lisser les à-coups
	 * d'un marché, assez court pour qu'un retournement de prix se voie. Elle est à
	 * trente le temps du lancement — au-dessous, trop de cotations n'atteignent pas
	 * les MINIMUM répondants et ne se publient pas du tout, et une fenêtre qui suit
	 * le prix de près ne sert à rien si elle ne montre aucun prix. À ramener à 15
	 * quand le nombre de répondants le permettra.
	 */
	const SALES_WINDOW = 30;

	/**
	 * Le chiffre d'affaires qui tient lieu d'entrée dans les relevés de prix, et la
	 * fenêtre qui le mesure.
	 *
	 * Une structure qui vend sur Ouvretaferme sans être jamais passée par l'écran de
	 * saisie ne pèse sur aucun prix, alors même que ses ventes sont exactement ce
	 * qu'un observatoire cherche. Le montant lui tient lieu de geste : au-dessus, on
	 * rattache ses produits pour que ses ventes soient rapportables à une cotation.
	 *
	 * ⚠️ Le seuil ne vaut que pour les structures qui ont **accepté le partage de
	 * données**, décision du 28/08/2026, qui renverse celle du 25/08 :
	 * `consentData` à NULL est un refus au même titre que 0, un consentement se donne
	 * et ne se présume pas. Mesuré ce jour-là, le lot considérait 373 structures, dont
	 * 315 non consentantes ; la garde ramène la population exposée à 58. Ce sont bien
	 * des structures exposées et non un débit : sur cet instantané, le lot ne
	 * rattachait aucun produit, avec la garde comme sans elle.
	 *
	 * Le gel ne retire rien de ce qui est déjà rattaché : c'est un robinet qu'on
	 * ferme, pas une purge. La sortie des structures déjà présentes est un chantier
	 * distinct, échelonné sur quatre mois.
	 *
	 * Trois mois et non trente jours : le seuil juge une activité, pas un pic. Une
	 * ferme qui vend en saison et rien en février doit rester dans le panel toute
	 * l'année, sans quoi le rattachement se ferait et se déferait au rythme des
	 * récoltes.
	 */
	const ATTACH_TURNOVER = 1000;
	const ATTACH_MONTHS = 3;

	/**
	 * Les effectifs en dessous desquels une base se lit avec précaution.
	 *
	 * Une zone publie dès MINIMUM_LOCAL répondants par cotation, mais l'effectif de
	 * la **zone** est une autre question : se situer dans une région qui compte
	 * quarante fermes, c'est se comparer à quarante voisins, pas à un marché. Le
	 * verdict et l'écart restent justes, ils portent simplement sur un panel
	 * dont la taille change ce qu'on peut en conclure.
	 *
	 * Deux paliers et non un seuil : à trente fermes la comparaison ne vaut presque
	 * rien et il faut le dire fort, à quatre-vingts elle vaut quelque chose et une
	 * réserve suffit. Un seul seuil aurait fait passer l'un pour l'autre.
	 */
	const SAMPLE_ALERT = 50;
	const SAMPLE_CAUTION = 100;

	/**
	 * Nombre de prix à saisir pour qu'une transmission soit acceptée.
	 *
	 * Un prix unique ne coûte rien à donner et ne vaut presque rien à recevoir : il
	 * n'alimente qu'une cotation, et celui qui l'a saisi n'aura rien à lire en
	 * retour — les relevés de prix sont un échange, pas un formulaire. Cinq est le point où
	 * la contribution commence à porter, et cela reste une minute de saisie.
	 *
	 * La règle vaut des deux côtés : tunnel public et écran des contributeurs. Une
	 * structure qui ne vend que trois choses ne peut donc pas transmettre — c'est le
	 * prix de la règle, assumé tant que le panel se construit.
	 */
	const MINIMUM_PRICES = 5;

	/**
	 * Le formulaire de transmission ne propose-t-il que les cotations de saison ?
	 *
	 * En marche normale, oui : demander le prix de la courge en juin est une
	 * question à laquelle personne ne peut répondre, et une liste de 145 lignes dont
	 * la moitié est hors sujet décourage la saisie.
	 *
	 * Levé au lancement. Les relevés de prix se remplissent à partir de rien : un producteur
	 * qui arrive en août ne peut renseigner que ce qui se vend en août, et ses prix
	 * d'hiver n'entreront jamais puisqu'il ne reviendra pas chaque mois. Tant que le
	 * panel se construit, mieux vaut une liste longue et complète qu'une liste juste
	 * et vide six mois sur douze.
	 *
	 * À repasser à TRUE quand les cotations d'hiver auront leurs répondants.
	 *
	 * ⚠️ Ne touche que la saisie. La saison continue de commander ce qui se publie
	 * (ReferenceLib) et ce qui s'affiche en résultat (ResultLib) : un prix de courge
	 * saisi en juin est conservé, il ne sort pas dans l'arrêté de juin.
	 */
	const SEASON_FILTER = FALSE;

	/**
	 * Le prévisionnel financier entre-t-il dans un arrêté ?
	 *
	 * C'est la moins directe des trois sources : un prix de vente espéré en début de
	 * saison, pas un prix pratiqué. Il vaut surtout pour les structures qui n'ont ni
	 * catalogue ni caisse, et à ce titre il élargit le panel — mais il tire aussi les
	 * prix vers ce qu'on voudrait vendre plutôt que vers ce qu'on vend.
	 *
	 * Le levier est ici parce que c'est un arbitrage, pas une constante technique :
	 * l'éteindre doit se faire d'un mot, sans toucher au calcul.
	 */
	const FORECAST_ENABLED = TRUE;

	/**
	 * Fenêtre au-delà de laquelle une source sans historique ne dit plus rien, en jours.
	 *
	 * Un produit et un prévisionnel ne portent que leur prix **courant** : ils n'en
	 * gardent pas la trace mois par mois. Les appliquer à une date d'il y a six mois
	 * étalerait le tarif d'aujourd'hui sur toute la période, et ferait passer cette
	 * platitude pour une mesure. Au-delà, seules les ventes — datées — parlent d'une
	 * date passée.
	 *
	 * En marche normale la question ne se pose pas, le cron n'arrêtant que la veille.
	 * Elle ne se pose qu'au rejeu (quotationRebuild).
	 */
	const HISTORY_DAYS = 30;

	/**
	 * Bornes de plausibilité d'un prix, dans l'unité de la cotation.
	 *
	 * Ce n'est pas la borne du schéma — celle-là laisse passer 999 999 € et ne
	 * protège de rien. Elle écarte les incohérences que la conversion d'unité
	 * amplifie : un produit dont l'unité est le gramme mais dont le tarif est au
	 * kilo ressort à 1 200 000 €/kg.
	 */
	const MIN_PRICE = 0.01;
	const MAX_PRICE = 500.0;

	/**
	 * Le poids d'une structure qui a vendu récemment, et la fenêtre qui le juge.
	 *
	 * Seul poids restant depuis le retrait de celui de l'adhésion, le 24/08/2026. Il
	 * ne porte que sur le **prix déclaré**, où il corrige un biais supposé — un tarif
	 * annoncé par qui ne vend plus rien vaudrait moins qu'un tarif annoncé par qui
	 * écoule sa production. Le prix constaté, lui, est déjà pondéré par les volumes :
	 * y ajouter ce poids compterait l'activité deux fois.
	 *
	 * ⚠️ **« Supposé » et non « mesuré » : gardé faute d'avoir pu le vérifier.**
	 * Mesuré sur l'arrêté du 21/08/2026, il déplace 731 lignes sur 1 669 de 0,60 % en
	 * médiane, sans biais de niveau (+0,07 % en moyenne, 393 hausses contre 338
	 * baisses) et sans se concentrer sur les petites zones. Il ne fait donc pas de
	 * mal — mais rien ne l'étaye non plus, et les deux tests qui trancheraient sont
	 * hors de portée aujourd'hui :
	 *
	 *   - **la fidélité** ne se compare pas : une structure inactive n'a aucun prix
	 *     constaté, par définition, donc rien à opposer à sa déclaration ;
	 *   - **la fraîcheur** ne se mesure pas encore : au 21/08, les déclarations des
	 *     actives ont 3,2 jours et celles des inactives 2,9 — tout le panel a saisi
	 *     dans la même semaine, les premières suggestions datant du 16 août.
	 *
	 * Le second test redevient possible dès que les prix commencent à vieillir. À
	 * refaire en octobre 2026 : si l'écart d'âge ne se creuse pas entre les deux
	 * populations, ce poids ne mesure rien et se retire comme l'autre.
	 */
	const ACTIVITY_WEIGHT = 2;
	const ACTIVITY_WINDOW = 30;

	/**
	 * Les parts que la mercuriale générale écarte de chaque côté d'une série, en
	 * **pourcentage entier**, comme les deux colonnes d'un groupe
	 * (`Community.quotationTrimLow` / `quotationTrimHigh`). Le défaut de ces colonnes vaut
	 * donc exactement ces valeurs-ci, que l'écran des réglages annonce comme « le réglage
	 * de Ouvretaferme » : les changer ici sans les changer là ferait démarrer un groupe
	 * neuf ailleurs que la mercuriale générale.
	 *
	 * ⚠️ **Un pourcentage entier et non une fraction, et le réglage voyage ainsi jusqu'à
	 * ses deux consommateurs**, qui l'indexent chacun à leur façon. La raison est mesurée :
	 * `1 - 0.90` vaut `0.09999999999999997780` quand `0.10` vaut `0.10000000000000000555`,
	 * si bien que `floor($total * (1 - 0.90))` et `floor($total * 0.10)` divergent sur
	 * **toute série de taille multiple de dix**. Dériver une part par une soustraction de
	 * fractions a déplacé l'axe de 169 histogrammes sur 5 017 sans qu'aucun test ne rougisse.
	 */
	const TRIM_SHARE_LOW = 10;
	const TRIM_SHARE_HIGH = 10;

	/**
	 * Les facteurs au-delà desquels un prix est écarté avant l'écrêtage, rapportés
	 * à la moyenne de la série brute : au-dessus de RATIO_HIGH fois cette moyenne,
	 * en dessous de cette moyenne divisée par RATIO_LOW.
	 *
	 * L'écrêtage aux déciles protège les séries fournies, pas les maigres : sur
	 * l'arrêté du 03/09/2026, 10 cotations sur les 75 d'un panel régional n'y
	 * perdaient pas une voix. Ce filtre-là ne dépend pas de l'effectif.
	 *
	 * ÷ 3 / × 3 déplace 72 lignes publiées sur 1 961 (une sur 27), dont 19 de plus
	 * de 2 % : discret sur l'ensemble, franc là où il mord. À 4 il en déplace 48, à
	 * 2 il en déplace 271 — c'est-à-dire qu'il cesse d'écarter des fautes de saisie
	 * pour écarter des prix légitimes. ⚠️ Il peut faire **monter** un prix quand
	 * c'est un prix trop bas qu'il retire.
	 *
	 * Il n'existe aucun écran d'administration pour la mercuriale générale : ces
	 * deux valeurs se changent en code. Un groupe pose les siennes en base, et part
	 * de celles-ci.
	 */
	const RATIO_HIGH = 3;
	const RATIO_LOW = 3;

	/**
	 * Le prévisionnel n'entre dans le prix publié que si les autres sources
	 * réunissent moins de FORECAST_THRESHOLD structures, et jamais au-delà de
	 * FORECAST_MAX_WEIGHT du résultat.
	 *
	 * C'est un renfort, pas une source : un prix prévu en début de saison n'a
	 * jamais été pratiqué. Il vaut mieux qu'une case vide sur une cotation peu
	 * fournie, il ne vaut pas mieux qu'une vente réelle.
	 *
	 * Porté de 20 à 40 le 25/08/2026. ⚠️ Le seuil n'est pas une porte mais la pente
	 * d'une rampe : le monter étend la portée du prévisionnel **et** alourdit son
	 * poids partout en dessous. Mesuré sur l'arrêté du 23/08, les deux effets réunis
	 * déplacent 1 058 lignes de 1,42 % en moyenne, pour un biais de +0,04 %.
	 *
	 * Ne se monte pas sans la garde de ReferenceLib::getForecastWeight() sur
	 * MIN_FORECASTS : sans elle, la même bascule faisait doubler une cotation
	 * nationale sur cinq prévisionnels non écrêtés.
	 */
	const FORECAST_THRESHOLD = 40;
	const FORECAST_MAX_WEIGHT = 0.5;

	/**
	 * L'écart toléré autour de la médiane des prévisionnels, avant de les écarter.
	 *
	 * 0.5 vaut « la moitié en dessous, la moitié au-dessus ». La borne est large à
	 * dessein : elle ne vise pas à resserrer le prévisionnel autour du marché — il a
	 * le droit d'être optimiste, c'est même sa nature — mais à écarter ce qui n'est
	 * pas un prix. Un fenouil à 128 € le kilo est une erreur d'unité, pas un espoir.
	 */
	const FORECAST_BAND = 0.5;

	/**
	 * L'écart minimal pour qu'une mise à jour automatique crée une nouvelle ligne.
	 *
	 * Les tarifs bougent au centime, souvent sans intention. Sans palier, une
	 * structure dont le catalogue vit remplirait l'historique d'une ligne par
	 * nuit — et un prix de relevé ne se lit pas au centime près.
	 */
	const AUTOMATIC_THRESHOLD = 0.10;

	/**
	 * Le nombre de cotations suivies au-delà duquel on cesse de présenter le suivi
	 * automatique.
	 *
	 * L'accroche s'adresse à quelqu'un qui ne connaît pas la fonctionnalité. Passé
	 * trois cotations suivies, la structure l'a manifestement comprise : lui
	 * réexpliquer en tête d'écran ce qu'elle fait déjà occupe la place d'une
	 * information qu'elle n'a pas.
	 *
	 * Trois et non une : un rattachement isolé peut être un essai, ou une
	 * proposition acceptée sans qu'on ait vu ce qu'elle enclenchait.
	 */
	const AUTOMATIC_LEARNED = 3;

	/**
	 * Le nombre d'adresses qu'un réseau invite en un envoi sur une collecte.
	 *
	 * Chaque adresse coûte deux lectures et un e-mail dans la même requête : au-delà, l'envoi
	 * se fait en plusieurs fois.
	 */
	const INVITATION_COMMUNITY = 50;

	/**
	 * Le nombre de jours pendant lesquels une adresse relancée par un réseau ne l'est pas de nouveau.
	 */
	const REMINDER_DELAY = 7;

	/**
	 * Les seuils qui découpent l'indice de confiance en trois niveaux.
	 *
	 * Ancrés sur ce que l'indice signifie, et non sur des quantiles : une marque
	 * calée sur la distribution du moment se déplacerait à mesure que le panel
	 * grossit, et ne voudrait plus dire la même chose d'une saison à l'autre.
	 *
	 * CONFIDENCE_LOW vaut le score exact d'une ligne corroborée par les deux
	 * sources au minimum de publication — cinq structures. En dessous, on en sait
	 * moins que sur le plus maigre des relevés qu'on accepte de publier.
	 *
	 * CONFIDENCE_HIGH est hors d'atteinte d'une source unique en pratique : il
	 * faudrait une centaine de structures pour l'atteindre sans corroboration,
	 * contre une trentaine avec. Le niveau haut dit donc « deux sources
	 * concordantes sur un panel correct », ce qui est une affirmation vérifiable.
	 */
	const CONFIDENCE_FLOOR = 20;
	const CONFIDENCE_HIGH = 62;
	const CONFIDENCE_LOW = 35;

	/**
	 * Les régions, par département.
	 *
	 * Le département est trop fin pour des relevés de prix — cent départements sur cent
	 * soixante cotations viderait chaque case — et la France entière trop grossière :
	 * un prix de vente directe n'est pas le même en Île-de-France et dans la Creuse.
	 * La FRAB publie d'ailleurs en deux colonnes régionales.
	 */
	const REGIONS = [
		// ⚠️ La seule zone du découpage qui ne suit pas l'administratif. La fusion de
		// 2016 a réuni deux territoires qui n'ont pas les mêmes prix : la vallée du
		// Rhône et les deux Savoie tirent vers le haut, le Massif central vers le bas.
		// Mesuré sur la tomate grappe, Rhône-Alpes est à +7 % et l'Auvergne à −3 % du
		// national — dix points que la région fusionnée écrasait en une valeur
		// qu'aucune des deux moitiés ne reconnaissait. Ne pas « réparer » cet écart au
		// découpage officiel, il est voulu.
		'RHA' => ['01', '07', '26', '38', '42', '69', '73', '74'],
		'AUV' => ['03', '15', '43', '63'],
		'BFC' => ['21', '25', '39', '58', '70', '71', '89', '90'],
		'BRE' => ['22', '29', '35', '56'],
		'CVL' => ['18', '28', '36', '37', '41', '45'],
		'COR' => ['2A', '2B', '20'],
		'GES' => ['08', '10', '51', '52', '54', '55', '57', '67', '68', '88'],
		'HDF' => ['02', '59', '60', '62', '80'],
		'IDF' => ['75', '77', '78', '91', '92', '93', '94', '95'],
		'NOR' => ['14', '27', '50', '61', '76'],
		'NAQ' => ['16', '17', '19', '23', '24', '33', '40', '47', '64', '79', '86', '87'],
		'OCC' => ['09', '11', '12', '30', '31', '32', '34', '46', '48', '65', '66', '81', '82'],
		'PDL' => ['44', '49', '53', '72', '85'],
		'PAC' => ['04', '05', '06', '13', '83', '84'],
		'OM' => ['971', '972', '973', '974', '976'],
	];

	/**
	 * Les régions calculées mais fermées à la lecture.
	 *
	 * L'outre-mer réunit cinq territoires trop disparates pour une médiane commune —
	 * un prix à Mayotte et un prix à La Réunion ne se moyennent pas plus qu'un prix
	 * belge et un prix suisse. Les arrêtés continuent de la calculer, comme le
	 * département : c'est ainsi que l'historique existera si elle s'ouvre.
	 */
	const REGIONS_CLOSED = ['OM'];

	public static function getRegions(): array {

		return array_diff_key(self::getAllRegions(), array_flip(self::REGIONS_CLOSED));

	}

	private static function getAllRegions(): array {

		return [
			'AUV' => s("Auvergne"),
			'BFC' => s("Bourgogne-FC"),
			'BRE' => s("Bretagne"),
			'CVL' => s("Centre-Val de Loire"),
			'COR' => s("Corse"),
			'GES' => s("Grand Est"),
			'HDF' => s("Hauts-de-France"),
			'IDF' => s("Île-de-France"),
			'NOR' => s("Normandie"),
			'NAQ' => s("Nouvelle-Aquitaine"),
			'OCC' => s("Occitanie"),
			'PDL' => s("Pays de la Loire"),
			'PAC' => s("PACA"),
			'RHA' => s("Rhône-Alpes"),
			'OM' => s("Outre-mer"),
		];

	}

	/**
	 * Les pays couverts par les relevés de prix.
	 *
	 * La zone euro seulement : la Suisse en est écartée parce qu'elle paie en
	 * francs, et qu'agréger deux devises dans une même médiane produirait un
	 * chiffre qui ne veut rien dire. L'ouvrir demanderait une conversion à la date
	 * de chaque relevé, pas seulement une ligne de plus ici.
	 *
	 * Seule la France est découpée en régions et en départements. La Belgique ne
	 * l'est pas : ses effectifs ne le permettraient pas, et son découpage
	 * administratif n'a rien de commun avec le nôtre — transposer les codes
	 * postaux français y donnerait des zones inventées.
	 */
	const COUNTRIES = ['FR', 'BE'];

	const COUNTRY_SPLIT = 'FR';

	public static function getCountries(): array {

		return [
			'FR' => s("France"),
			'BE' => s("Belgique"),
		];

	}

	/**
	 * Si la vue par département est ouverte à la lecture.
	 *
	 * Les arrêtés la calculent toujours — c'est ainsi que l'historique existera le
	 * jour de l'ouverture —, mais on ne la propose pas encore : à cette
	 * participation, un panel départemental tient en cinq structures et le prix
	 * qu'on en tire n'a pas la solidité que sa précision laisse croire.
	 */
	public static function hasDepartments(): bool {
		return LIME_ENV === ENV_DEV;
	}

	/**
	 * L'effectif à partir duquel une région entre dans la comparaison.
	 *
	 * Distinct de SAMPLE_ALERT, qui gradue la prudence d'une lecture : celui-ci
	 * décide ce qui se publie, et il se descend au fur et à mesure que le panel
	 * grossit sans que la formulation des réserves ait à bouger.
	 */
	const REGIONS_MINIMUM = 30;

	// Des prix publiés et non des fermes : deux départements de sept fermes peuvent publier un prix et six.
	const MAP_COMPARISON_PRICES = 10;

	#[\ClosedSource]
	const REGIONS_USERS = [];

	public static function hasRegionComparison(\user\User $eUser): bool {

		return ($eUser->notEmpty() and in_array($eUser['id'], self::REGIONS_USERS, TRUE));

	}

	/**
	 * La zone demandée, ramenée à une zone qui existe et qu'on sert.
	 *
	 * L'URL se forge : un département fermé à la lecture doit retomber ailleurs,
	 * sans quoi la fermeture ne tiendrait qu'au menu déroulant. Il retombe sur sa
	 * **région** et non sur la France — c'est la zone la plus proche qui reste
	 * lisible, et un lien partagé y garde le maximum de sens. La région est aussi
	 * celle qui répond : elle réunit assez de structures pour passer le seuil de
	 * publication là où le département reste en dessous.
	 */
	public static function getArea(?string $area): string {

		if($area === NULL) {
			return self::COUNTRY_SPLIT;
		}

		if(in_array($area, self::COUNTRIES, TRUE)) {
			return $area;
		}

		if(isset(self::REGIONS[$area])) {
			return in_array($area, self::REGIONS_CLOSED, TRUE) ? self::COUNTRY_SPLIT : $area;
		}

		if(isset(self::getDepartments()[$area]) and self::hasDepartments() === FALSE) {

			$region = self::getRegionByDepartment($area);

			// Le repli ne peut pas mener dans une région elle-même fermée : un
			// département d'outre-mer retomberait sinon sur une zone que le sélecteur
			// ne propose pas et que la page ne saurait pas nommer.
			return ($region === NULL or in_array($region, self::REGIONS_CLOSED, TRUE)) ? self::COUNTRY_SPLIT : $region;

		}

		if(self::hasDepartments() and isset(self::getDepartments()[$area])) {
			return $area;
		}

		return self::COUNTRY_SPLIT;

	}

	/**
	 * Le niveau d'un indice de confiance : 1 faible, 2 moyen, 3 haut.
	 *
	 * Trois niveaux et non le nombre : un « 73/100 » affiché rouvre la conversation
	 * sur la fabrication du prix qu'on vient justement de fermer, et se lit comme
	 * une note donnée à la cotation.
	 */
	public static function getConfidenceLevel(?int $confidence): ?int {

		if($confidence === NULL) {
			return NULL;
		}

		if($confidence >= self::CONFIDENCE_HIGH) {
			return 3;
		}

		return ($confidence >= self::CONFIDENCE_LOW) ? 2 : 1;

	}

	public static function getConfidenceLabel(int $level): string {

		return match($level) {
			1 => s("Panel réduit ou source unique, ordre de grandeur"),
			2 => s("Panel correct, prix utilisable"),
			3 => s("Sources concordantes sur un panel fourni"),
		};

	}

	/**
	 * Le niveau d'agrégation d'une zone.
	 *
	 * Déduit et non stocké : une zone est un pays, une région, un département ou un
	 * groupe, et sa forme suffit à le dire. Un identifiant de groupe est le seul cas
	 * numérique qui ne soit pas un département.
	 */
	/**
	 * Le nom d'une zone, quel que soit son niveau.
	 *
	 * Un seul point d'entrée : les en-têtes de colonnes, les titres et les jetons
	 * nommaient chacun la zone à leur façon, en piochant dans REGIONS ou
	 * getCountries() selon ce qu'ils savaient d'elle.
	 */
	public static function getAreaName(string $area): string {

		// ⚠️ `REGIONS` associe un code à ses **départements**, pas à son libellé : ce
		// sont `getRegions()` et `getCountries()` qui portent les noms.
		return match(self::getLevel($area)) {
			\quotation\Reference::COUNTRY => self::getCountries()[$area] ?? $area,
			\quotation\Reference::REGION => self::getRegions()[$area] ?? $area,
			\quotation\Reference::DEPARTMENT => $area,
			\quotation\Reference::COMMUNITY => $area,
			\quotation\Reference::COMMUNITY_DEPARTMENT => self::splitCommunityArea($area)[1],
		};

	}

	// ⚠️ `PAC` est le code stocké dans `quotationReference.area`, `PACA` n'est qu'une
	// forme d'affichage : écrire l'une pour l'autre fait chercher une zone inexistante.
	const REGIONS_SHORT = ['PAC' => 'PACA'];

	public static function getAreaShortName(string $area): string {

		return match(self::getLevel($area)) {
			\quotation\Reference::COUNTRY => self::getCountries()[$area] ?? $area,
			default => self::REGIONS_SHORT[$area] ?? $area,
		};

	}

	public static function getLevel(string $area): string {

		if(in_array($area, self::COUNTRIES, TRUE)) {
			return \quotation\Reference::COUNTRY;
		}

		if(isset(self::REGIONS[$area])) {
			return \quotation\Reference::REGION;
		}

		if(isset(self::getDepartments()[$area])) {
			return \quotation\Reference::DEPARTMENT;
		}

		// Avant `splitCommunityArea()`, dont le motif prendrait aussi un code de région. Une zone de
		// région n'existe que dans les prix figés d'une collecte, jamais dans un arrêté : aucun niveau
		// ne la décrit, et un appelant qui la recevrait se tromperait sans rien signaler.
		if(self::splitCommunityRegionArea($area) !== NULL) {
			throw new \NotExpectedAction('Collect region area has no level');
		}

		if(self::splitCommunityArea($area) !== NULL) {
			return \quotation\Reference::COMMUNITY_DEPARTMENT;
		}

		return \quotation\Reference::COMMUNITY;

	}

	public static function getCommunityArea(int $communityId, string $department): string {
		return $communityId.'-'.$department;
	}

	public static function getCommunityRegionArea(int $communityId, string $region): string {
		return $communityId.'-'.$region;
	}

	/**
	 * La région d'une zone de collecte, si c'en est une.
	 *
	 * @return array{0: int, 1: string}|null
	 */
	public static function splitCommunityRegionArea(string $area): ?array {

		if(preg_match('/^([0-9]+)-([A-Z]{3})$/', $area, $match) !== 1) {
			return NULL;
		}

		if(isset(self::REGIONS[$match[2]]) === FALSE or in_array($match[2], self::REGIONS_CLOSED, TRUE)) {
			return NULL;
		}

		return [(int)$match[1], $match[2]];

	}

	/**
	 * Le code d'une zone d'une collecte, sa région ou son département. Le réseau n'en a pas.
	 */
	public static function getCollectAreaCode(string $area): ?string {
		return self::splitCommunityRegionArea($area)[1] ?? self::splitCommunityArea($area)[1] ?? NULL;
	}

	/**
	 * @return array{0: int, 1: string}|null
	 */
	public static function splitCommunityArea(string $area): ?array {

		if(preg_match('/^([0-9]+)-([0-9A-Z]{2,3})$/', $area, $match) !== 1) {
			return NULL;
		}

		return [(int)$match[1], $match[2]];

	}

	/**
	 * Une zone qui se décompose en régions.
	 *
	 * Le découpage régional n'existe qu'en France : sur la Belgique il n'y a rien à
	 * découper, et servir les régions françaises sous un prix belge donnerait une
	 * comparaison sans objet.
	 */
	public static function hasRegions(string $area): bool {
		return ($area === self::COUNTRY_SPLIT or self::getLevel($area) === \quotation\Reference::REGION or self::getLevel($area) === \quotation\Reference::DEPARTMENT);
	}

	/**
	 * La région d'un département, ou NULL s'il n'est pas au découpage.
	 */
	public static function getRegionByDepartment(string $department): ?string {

		foreach(self::REGIONS as $region => $departments) {
			if(in_array($department, $departments, TRUE)) {
				return $region;
			}
		}

		return NULL;

	}

	/**
	 * Les départements français, pour le sélecteur de zone.
	 *
	 * Dérivés de REGIONS et non recopiés : deux listes du même découpage
	 * finiraient par diverger.
	 */
	public static function getDepartments(): array {

		$departments = [];

		foreach(self::REGIONS as $region => $codes) {
			foreach($codes as $code) {
				$departments[$code] = $code;
			}
		}

		ksort($departments, SORT_NATURAL);

		return $departments;

	}

	/**
	 * Le code pays d'une structure, ou NULL si les relevés de prix ne le couvrent pas.
	 *
	 * Une structure sans pays renseigné est tenue pour française : c'est le cas
	 * de l'immense majorité, et le champ n'est pas obligatoire.
	 */
	public static function getCountry(?string $code): ?string {

		$code = $code ?? self::COUNTRY_SPLIT;

		return in_array($code, self::COUNTRIES, TRUE) ? $code : NULL;

	}

	/**
	 * Toutes les zones auxquelles une structure appartient, du pays au
	 * département.
	 *
	 * C'est la liste des lignes de référence qu'un de ses prix alimente.
	 */
	public static function getAreas(?string $countryCode, ?string $postcode): array {

		$country = self::getCountry($countryCode);

		if($country === NULL) {
			return [];
		}

		$areas = [\quotation\Reference::COUNTRY => $country];

		if($country !== self::COUNTRY_SPLIT) {
			return $areas;
		}

		$department = self::getDepartment($postcode);
		$region = self::getRegion($postcode);

		if($department !== NULL) {
			$areas[\quotation\Reference::DEPARTMENT] = $department;
		}
		if($region !== NULL) {
			$areas[\quotation\Reference::REGION] = $region;
		}

		return $areas;

	}

	public static function getAreaDepartment(?string $countryCode, ?string $postcode): ?string {
		return self::getAreas($countryCode, $postcode)[\quotation\Reference::DEPARTMENT] ?? NULL;
	}

	/**
	 * Le département d'un code postal, ou NULL s'il ne dit rien d'exploitable.
	 *
	 * L'outre-mer tient sur trois chiffres. La Corse n'est pas distinguée : son
	 * code postal porte 20, et rien dans les deux premiers chiffres ne sépare la
	 * Corse-du-Sud de la Haute-Corse.
	 *
	 * Le code découpé n'est rendu que s'il figure dans `getDepartments()`, la liste
	 * que le périmètre d'une collecte exige (`Collect::departments.unknown`). Les deux
	 * premiers caractères d'un code postal ne nomment pas toujours un département :
	 * 99999, « [NON-DIFFUSIBLE] » que la base Sirene pose sur une adresse protégée,
	 * Saint-Pierre-et-Miquelon (975) ou la Nouvelle-Calédonie (988), qui n'en sont pas.
	 */
	public static function getDepartment(?string $postcode): ?string {

		if($postcode === NULL or mb_strlen($postcode) < 2) {
			return NULL;
		}

		$department = (mb_substr($postcode, 0, 2) === '97') ? mb_substr($postcode, 0, 3) : mb_substr($postcode, 0, 2);

		return isset(self::getDepartments()[$department]) ? $department : NULL;

	}

	/**
	 * La région d'un code postal, ou NULL s'il ne dit rien d'exploitable.
	 */
	public static function getRegion(?string $postcode): ?string {

		$department = self::getDepartment($postcode);

		if($department === NULL) {
			return NULL;
		}

		foreach(self::REGIONS as $region => $departments) {

			if(in_array($department, $departments, TRUE)) {
				return $region;
			}

		}

		return NULL;

	}

}
?>
