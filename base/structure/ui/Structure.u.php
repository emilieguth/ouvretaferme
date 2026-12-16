<?php
namespace structure;

class StructureUi {

	use \Notifiable;

	public function __construct() {
		\Asset::css('structure', 'structure.css');
		\Asset::js('structure', 'structure.js');
	}

	public static function getInstance(Structure $eStructure): StructureCommonUi {

		$class = self::getClass($eStructure);
		return new $class;

	}

	/**
	 * La couleur d'un collectif, en déclaration de jeton, à poser sur sa bande ou sur `<body>`.
	 *
	 * Seule une AMAP en a une, celle de l'univers AMAP, que le gabarit d'une structure lui donne
	 * déjà. Un réseau, un groupe de formation et une structure comptable gardent l'apparence de
	 * Ouvretaferme sur toutes leurs pages (décidé le 2026-11-13 pour le réseau), espace membres
	 * compris : la bande est alors celle de tous les autres écrans.
	 */
	public static function getCommunityColor(Structure $eStructure): string {

		if($eStructure->isAmap()) {
			return '--community: var(--amap)';
		}

		return '';

	}

	/**
	 * L'icône d'une rubrique d'un groupe (`StructureCommunityUi::getNavItems()`), devant son libellé
	 * dans la colonne du gabarit, et sur l'appel à suivre une formation
	 * (`CourseStartUi`).
	 */
	public static function getCommunityTabIcon(string $tab): string {

		return match($tab) {
			'' => '',
			'home' => 'speedometer2',
			'members' => 'people-fill',
			'structures', 'schools' => 'producer-fill',
			'production' => 'flower1',
			'learning' => 'mortarboard-fill',
			'quotation' => 'clipboard-data',
			'aid' => 'piggy-bank',
			'profile' => 'person-fill',
			'settings' => 'gear-fill',
		};

	}

	/**
	 * L'UI qui répond pour cette structure.
	 *
	 * ⚠️ Le type se résout **ici et une seule fois**, y compris celui d'un groupe : chaque
	 * type de groupe a sa classe, qui porte ses mots et ce qu'elle fait de différent. Un type de
	 * groupe de plus est une classe de plus et pas un `match` de plus au fond d'un écran.
	 *
	 * `StructureCommunityUi` est la classe de base des trois : elle porte ce qu'ils rendent à
	 * l'identique, et répond seule pour un groupe dont le type n'est pas lu, comme l'intertitre
	 * « Mes groupes » du sélecteur (`SelectorUi::getGroups()`).
	 */
	public static function getClass(Structure $eStructure): string {

		return match($eStructure['type']) {
			Structure::PRODUCER => '\structure\StructureProducerUi',
			Structure::SHOP => '\structure\StructureShopUi',
			Structure::AMAP => '\structure\StructureAmapUi',
			Structure::COMMUNITY => match($eStructure['communityType']) {
				Structure::EDUCATION => '\structure\StructureEducationUi',
				Structure::NETWORK => '\structure\StructureNetworkUi',
				Structure::ACCOUNTING => '\structure\StructureAccountingUi',
				NULL => '\structure\StructureCommunityUi'
			},
		};

	}

	/** La couleur d'un collectif en attribut `style`, ou rien (`getCommunityColor()`). */
	public static function getCommunityColorStyle(Structure $eStructure): string {

		$color = self::getCommunityColor($eStructure);

		return ($color === '') ? '' : ' style="'.$color.'"';

	}

	/**
	 * Le mot que ce type de structure emploie pour cette idée.
	 *
	 * ⚠️ **Une clé inconnue ne fait pas tomber l'écran.** Le `match` de chaque classe n'a pas de
	 * `default` et lève un `UnhandledMatchError` : c'est juste sur un enum, dont toute valeur hors
	 * jeu est un bug qu'il faut voir tomber, mais `$text` est une chaîne libre que l'appelant
	 * choisit. Un écran peut légitimement demander un mot que ce type-là n'a jamais eu à dire.
	 *
	 * Le coût de la disproportion est mesuré : la clé `updateLegal` manquait à `StructureProducerUi`
	 * et emportait le panneau juridique de deux fermes actives (12/09/2026). Un titre vide se voit
	 * et se répare ; une page blanche cache ce qui l'a causée.
	 *
	 * ⚠️ Ce filet n'excuse pas une clé manquante, et il n'efface pas le refus **délibéré** : une
	 * classe qui ne veut pas d'une clé l'écrit `=> throw new \UnsupportedException()`, comme
	 * `StructureAmapUi` pour `updateLegal`, et cette exception-là continue de remonter.
	 */
	public static function getText(Structure $eStructure, string $text, mixed $value = 1): string {

		$class = self::getClass($eStructure);

		try {
			return $class::getText($eStructure, $text, $value);
		} catch(\UnhandledMatchError) {
			return '';
		}

	}

	public static function link(Structure $eStructure, bool $newTab = FALSE): string {
		return '<a href="'.\planning\TabUi::url($eStructure).'" '.($newTab ? 'target="_blank"' : '').'>'.encode($eStructure['name']).'</a>';
	}

	public static function getPanelHeader(Structure $eStructure): string {

		$h = self::getLogo($eStructure, '2rem').'  ';
		$h .= encode($eStructure['name']);

		return $h;

	}

	/**
	 * Les attributs d'un jeton qui ouvre sa feuille, au clic comme au survol : ceux de la barre d'une ferme
	 * (`StructureNavTemplate`) et ceux de la barre d'un réseau ou d'une AMAP (`StructureCommunityUi::getBar()`),
	 * qu'une réponse ajax redessine sans gabarit.
	 */
	public static function getSectionGestures(): string {
		return attr('onclick', 'Structure.changeSection(this, "click")').' '.attr('onmouseenter', 'Structure.changeSection(this, "mouseenter", 200)').' onmouseleave="Structure.clearSection(this)"';
	}

	public static function getOrganic(): array {
		return [
			Structure::NO => s("Non"),
			Structure::YES => s("Oui"),
			Structure::CONVERSION => s("En conversion"),
		];
	}

	/**
	 * Les réponses du formulaire, où « Oui » seul ne dit pas qu'il faut une certification. Le libellé court
	 * reste celui des documents, factures électroniques comprises.
	 */
	public static function getOrganicChoices(): array {
		return [
			Structure::NO => s("Non"),
			Structure::YES => s("Oui, certifiée"),
			Structure::CONVERSION => s("En conversion"),
		];
	}

	public static function getOrganicLogo(string $organic, string $size): string {

		if($organic === Structure::CONVERSION) {

			// Du texte là où les autres marques sont des images : il lui faut sa propre
			// pastille pour rester lisible sur la photo d'un produit.
			\Asset::css('structure', 'structure.css');

			return '<span class="structure-organic-conversion">'.s("En conversion").'</span>';

		} else if($organic === Structure::YES) {
			return \Asset::image('structure', 'organic.png', ['style' => 'height: '.$size]);
		} else {
			return '';
		}

	}

	public static function getQualitiesLabels(): array {
		return [
			Structure::DEMETER => s("Demeter"),
			Structure::NATURE_PROGRES => s("Nature & Progrès"),
			Structure::BIO_COHERENCE => s("Bio Cohérence"),
		];
	}

	public static function getQualitiesLogos(?\Set $qualities, string $size): string {

		if($qualities === NULL) {
			return '';
		}

		$list = '';

		foreach(Structure::model()->getPropertySet('qualities') as $quality) {

			if($qualities->value($quality)) {
				$list .= self::getQualityLogo($quality, $size);
			}

		}

		return $list;

	}

	public static function getQualityLogo(int $quality, string $size): string {
		return \Asset::image('structure', Structure::getQualities()[$quality].'.png', ['style' => 'height: '.$size]);
	}

	public static function websiteLink(Structure $eStructure, bool $newTab = TRUE, string $class = ''): string {
		if($eStructure['url'] !== NULL) {
			return '<a href="'.encode($eStructure['url']).'" '.($newTab ? 'target="_blank"' : '').($class !== '' ? ' class="'.$class.'"' : '').'>'.encode($eStructure['name']).'</a>';
		} else {
			return encode($eStructure['name']);
		}
	}

	public static function url(Structure $eStructure): string {

		$eStructure->expects(['type']);

		return match($eStructure['type']) {
			Structure::COMMUNITY => '/groupe/'.$eStructure['id'],
			Structure::PRODUCER, Structure::SHOP => '/ferme/'.$eStructure['id'],
			Structure::AMAP => $eStructure->getAmapUrl(),
		};
	}

	/**
	 * L'adresse de la fiche publique d'une ferme.
	 *
	 * Distincte de url(), qui rend la même chose pour un SHOP : la fiche le refuse, et c'est ici
	 * que la borne se pose plutôt qu'après coup. Une structure qui n'en a pas rend
	 * la chaîne vide, ce que les écrans lisent déjà pour décider entre un lien et un bloc inerte.
	 *
	 * NONE passe par là aussi, et c'est la raison d'être du point unique : « Personne » retire la
	 * page sans effacer le nom, et les trois écrans qui mènent à une fiche le lisent déjà ainsi.
	 */
	public static function urlProfile(Structure $eStructure): string {

		$eStructure->expects(['type', 'profileVisibility']);

		return (
			$eStructure['type'] === Structure::PRODUCER and
			$eStructure['profileVisibility'] !== Structure::NONE
		) ? '/ferme/'.$eStructure['id'] : '';

	}

	public static function urlBase(Structure $eStructure): string {

		if($eStructure->empty()) {
			$eStructure = Structure::getConnected();
		}

		return '/'.$eStructure['id'];
	}

	public static function urlStructure(Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'];
	}

	/**
	 * Le contenu d'un interstitiel, chargé par-dessus la page qui le demande.
	 */
	public static function urlInterstitial(Structure $eStructure, string $name): string {
		return self::urlStructure($eStructure).'/interstitiel/'.$name;
	}

	public static function urlCommunity(Structure $eStructure, \structure\Section $eSection = new \structure\Section()): string {

		// ⚠️ Le tableau de bord est le seul écran de portée sans suffixe à lui : il prend
		// `/section/{id}`, la forme que le produit emploie déjà pour les portées — la saison, la
		// région. L'adresse nue reste l'adresse nue, aucune sentinelle du genre `/section/none`.
		return '/groupe/'.$eStructure['id'].($eSection->notEmpty() ? '/section/'.$eSection['id'] : '');

	}

	/**
	 * Le sous-groupe regardé, en segment de l'adresse et non en paramètre.
	 *
	 * ⚠️ Il se pose **avant** la requête : `urlCommunityCompare()` rend déjà `?season=&plant=`, et
	 * une portée concaténée à la fin s'y serait rangée comme une option de plus. Une adresse ne se
	 * compose pas par ajout de chaîne.
	 */
	private static function urlCommunitySection(string $url, \structure\Section $eSection): string {
		return $url.($eSection->notEmpty() ? '/'.$eSection['id'] : '');
	}

	public static function urlCommunityProfile(Structure $eStructure): string {
		return self::urlCommunity($eStructure).'/profil';
	}

	public static function urlCommunitySchools(Structure $eStructure): string {
		return self::urlCommunityFarms($eStructure).'/ecole';
	}

	public static function urlCommunityFarmsManage(Structure $eStructure): string {
		return self::urlCommunityFarms($eStructure).'/gerer';
	}

	public static function urlCommunityFarmsMine(Structure $eStructure): string {
		return self::urlCommunity($eStructure).'/mes-fermes';
	}

	public static function urlCommunityFarms(Structure $eStructure, \structure\Section $eSection = new \structure\Section()): string {
		return self::urlCommunitySection(self::urlCommunity($eStructure).'/fermes', $eSection);
	}

	public static function urlCommunityMembers(Structure $eStructure, \structure\Section $eSection = new \structure\Section()): string {
		return self::urlCommunitySection(self::urlCommunity($eStructure).'/membres', $eSection);
	}

	public static function urlCommunityVegetable(Structure $eStructure, \structure\Section $eSection = new \structure\Section()): string {
		return self::urlCommunitySection(self::urlCommunity($eStructure).'/maraichage', $eSection);
	}

	public static function urlCommunityCompare(Structure $eStructure, \structure\Section $eSection = new \structure\Section()): string {
		return self::urlCommunitySection(self::urlCommunity($eStructure).'/comparer', $eSection);
	}

	public static function urlCommunityLearning(Structure $eStructure): string {
		return self::urlCommunity($eStructure).'/formations';
	}

	public static function urlCommunityAid(Structure $eStructure): string {
		return self::urlCommunity($eStructure).'/aides';
	}

	// L'adresse ne porte pas le mot de l'écran : le titre vient de getText() et vaut « promotions »,
	// « groupes de travail » ou « antennes » selon le type, quand l'adresse, elle, ne bouge pas.
	public static function urlCommunitySections(Structure $eStructure): string {
		return self::urlCommunity($eStructure).'/sous-groupes';
	}

	/**
	 * `$inviteKey`, la clé de l'invitation d'AMAP qui a fait créer la structure, et que la page d'arrivée
	 * propose d'accepter en premier.
	 */
	public static function urlStart(Structure $eStructure, ?string $inviteKey = NULL): string {
		return '/structure/structure:start?id='.$eStructure['id'].(($inviteKey !== NULL) ? '&inviteKey='.urlencode($inviteKey) : '');
	}

	public static function urlAmapDashboard(Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/tableau-de-bord';
	}

	public static function urlAmapCustomers(Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/adherents';
	}

	public static function urlAmapWallets(Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/cagnottes-adherents';
	}

	public static function urlAmapProducers(Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/producteurs';
	}

	public static function urlAmapContracts(Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/producteurs/contrats';
	}

	public static function urlAmapReferents(Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/referents';
	}

	public static function urlAmapDistributions(Structure $eStructure): string {
		return '/ferme/'.$eStructure['id'].'/distributions';
	}

	public static function urlStructureGeneral(Structure $eStructure): string {
		return '/structure/structure:update?id='.$eStructure['id'];
	}

	public static function getSettingsGeneralName(Structure $eStructure): string {

		if($eStructure->isAmap()) {
			return self::getText($eStructure, 'settingsGeneral');
		} else if($eStructure->isCommunity()) {
			return s("Administrer");
		} else {
			return s("Paramétrage");
		}

	}

	/**
	 * ⚠️ Un groupe vise l'onglet par `&tab=` et non par une ancre (`StructureCommunityUi::getUpdateTabs()`) :
	 * l'ancre d'un panneau fermé ne mène nulle part.
	 */
	public static function urlSharing(Structure $eStructure): string {

		if($eStructure->isCommunity()) {
			return self::urlStructureGeneral($eStructure).'&tab=structure-sharing';
		} else {
			return self::urlStructureGeneral($eStructure).'#structure-sharing';
		}

	}

	/**
	 * Le profil public d'une structure : ce qu'elle montre, et à qui.
	 *
	 * Les cinq premiers champs existaient déjà et se réglaient à l'administratif, où ils
	 * voisinaient le SIRET et l'e-mail légal. Ils vivent ici parce qu'ils font une même chose :
	 * donner un visage. La bascule les gouverne tous.
	 */
	public function updateProfile(Structure $eStructure, \structure\System $eSystem, \Collection $cProduction, array $properties): string {

		$ui = new \structure\ProfileUi();

		// ⚠️ L'aperçu se rend par le **code de la fiche**, jamais par une reproduction : deux
		// rendus d'une même chose divergent au premier changement, et c'est l'aperçu qui devient
		// faux — celui que personne ne recette, puisqu'il a l'air juste.
		//
		// Le voisinage n'y est pas, et ce n'est pas un oubli : il est borné au lecteur, donc il
		// dirait ce que **cette** personne voit et non ce que la fiche montre d'elle-même.
		// Le bandeau dit à qui la fiche est montrée, ce qui n'a de sens que là où l'audience se
		// règle : sans `profileVisibility` dans la liste du formulaire (`getPropertiesProfile()`),
		// le champ n'existe pas et la phrase annoncerait un réglage introuvable.
		$h = in_array('profileVisibility', $properties, TRUE) ? '<div class="util-block-info"><p>'.self::getProfileAudience($eStructure).'</p></div>' : '';

		// Sans son propre .container : la page de réglage est déjà dans celui du gabarit, et
		// .container se dimensionne sur l'écran, pas sur son parent.
		$h .= $ui->getIdentity($eStructure, container: FALSE);

		$blocks = $ui->getScene($eSystem, $cProduction);
		$blocks .= $ui->getProductions($cProduction);

		// Même règle que la fiche : une page qui n'a que son titre se lit comme une panne, et le
		// message ne s'écrit qu'une fois qu'on sait qu'aucun bloc n'a de contenu.
		$h .= ($blocks === '') ? $ui->getEmptyNotice($eStructure, TRUE) : $blocks;

		return $h;

	}

	/**
	 * Le formulaire du profil, sur sa propre page de Paramètres ou dans le panneau de la communauté.
	 *
	 * Séparé de l'aperçu et non déplié sous lui : un écran qui porte les deux oblige à défiler
	 * entre un champ et son effet pour vérifier ce qu'on vient de changer.
	 *
	 * `$properties` est la liste que l'action construit (`StructureLib::getPropertiesProfile()`),
	 * et `$action` l'adresse de cette action : la communauté poste à la sienne, qui porte sa propre
	 * garde.
	 */
	public function updateProfileForm(Structure $eStructure, array $properties, string $action): string {

		$form = new \util\FormUi();

		$h = $form->openAjax($action, ['id' => 'structure-update-profile']);

			$h .= $form->hidden('id', $eStructure['id']);

			$h .= $form->group(
				(self::p('logo')->label)($eStructure),
				new \media\StructureLogoUi()->getCamera($eStructure, size: '10rem')
			);

			$h .= $form->group(
				(self::p('banner')->label)($eStructure),
				new \media\StructureBannerUi()->getCamera($eStructure, width: '32rem', height: 'auto')
			);

			$h .= $form->dynamicGroups($eStructure, $properties);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return $h;

	}


	/**
	 * À qui cette fiche est montrée, dit sur la page qui la règle.
	 *
	 * Un aperçu qui ne dit pas son audience ne renseigne qu'à moitié : on voit ce qui s'affiche
	 * sans savoir devant qui. Les trois phrases suivent les trois valeurs de `profileVisibility`.
	 */
	public static function getProfileAudience(Structure $eStructure): string {

		$eStructure->expects(['profileVisibility']);

		return match($eStructure['profileVisibility']) {
			Structure::PUBLIC => s("Cette fiche est visible de tout le monde, y compris sans compte."),
			Structure::NONE => s("Cette fiche n'est visible de personne : seuls les membres de la ferme peuvent l'ouvrir."),
			default => s("Cette fiche est visible des groupes dont vous êtes membre, et des membres de la communauté que suit une personne qui gère la ferme.")
		};

	}

	public static function urlStructureProfile(Structure $eStructure): string {
		return '/structure/structure:updateProfile?id='.$eStructure['id'];
	}

	public static function urlStructureProfileEdit(Structure $eStructure): string {
		return '/structure/structure:updateProfileEdit?id='.$eStructure['id'];
	}

	public static function urlStructureVat(Structure $eStructure): string {
		return '/structure/configuration:updateVat?id='.$eStructure['id'];
	}

	public static function urlStructureApi(Structure $eStructure): string {
		return '/structure/apiKey:manage?structure='.$eStructure['id'];
	}

	public static function urlDataExport(Structure $eStructure): string {
		return '/structure/structure:export?id='.$eStructure['id'];
	}

	public static function urlDataImport(Structure $eStructure): string {
		return '/structure/structure:import?id='.$eStructure['id'];
	}

	public static function urlDataCustomers(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/configuration/adherents';
	}

	public static function urlStructureTeam(Structure $eStructure, ?string $view = NULL): string {

		$view ??= $eStructure->getView('viewTeamCategory');

		return match($view) {
			Member::TEAM => self::urlTeam($eStructure),
			Member::ROLE => self::urlRole($eStructure),
		};

	}

	public static function urlTeam(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/equipe';
	}

	/**
	 * L'écran des membres, qui n'est pas au même endroit selon le type de la structure.
	 *
	 * ⚠️ `route.c.php` ne route `/ferme/{id}/equipe` que pour une ferme : y renvoyer un groupe rend
	 * « La page que vous avez demandée n'existe pas ! » sous un message de succès.
	 */
	public static function urlMembers(Structure $eStructure): string {

		$eStructure->expects(['type']);

		return $eStructure->isCommunity()
			? self::urlCommunityMembers($eStructure)
			: self::urlTeam($eStructure);

	}

	/**
	 * Les rôles d'un réseau sont un onglet de son administration (`StructureCommunityUi::getUpdateTabs()`),
	 * ceux d'une ferme une page de son équipe.
	 */
	public static function urlRole(Structure $eStructure): string {

		$eStructure->expects(['type']);

		return $eStructure->isCommunity()
			? self::urlStructureGeneral($eStructure).'&tab=structure-roles'
			: self::urlStructure($eStructure).'/roles';

	}

	/**
	 * Sans plateforme, l'accueil de la structure : l'adresse sert aussi de cible à des redirections, et
	 * celle des factures électroniques y renverrait.
	 */
	public static function urlInvoicingOnboarding(\structure\Structure $eStructure = new Structure()): string {
		return \invoicing\PlatformUi::url($eStructure, ':onboarding') ?? self::urlBase($eStructure);
	}

	public static function urlInvoicingSell(\structure\Structure $eStructure = new Structure()): string {
		return self::urlBase($eStructure).'/facturation-electronique/ventes/';
	}

	public static function urlInvoicingBuy(\structure\Structure $eStructure = new Structure()): string {
		return self::urlBase($eStructure).'/facturation-electronique/achats/';
	}

	public static function urlInvoicingReporting(\structure\Structure $eStructure = new Structure()): string {
		return self::urlBase($eStructure).'/facturation-electronique/e-reporting/';
	}

	public static function urlBankOperations(\structure\Structure $eStructure = new Structure()): string {
		return self::urlBase($eStructure).'/banque/operations';
	}

	public static function urlAssets(\structure\Structure $eStructure = new Structure()): string {
		return self::urlFinancialYear(eStructure: $eStructure).'/immobilisations';
	}

	public static function urlOverview(\structure\Structure $eStructure = new Structure(), string $view = '', ?\financialYear\FinancialYear $eFinancialYear = NULL): string {
		return self::urlFinancialYear($eFinancialYear, $eStructure).'/etats-financiers/'.$view;
	}

	public static function urlJournal(\structure\Structure $eStructure = new Structure(), ?\financialYear\FinancialYear $eFinancialYear = NULL): string {
		return \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/journal';
	}

	public static function urlBank(\structure\Structure $eStructure = new Structure(), ?\financialYear\FinancialYear $eFinancialYear = NULL): string {
		return \structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/bank';
	}

	public static function urlAnalyzeWorkingTime(Structure $eStructure, ?int $year = NULL, ?string $category = NULL): string {
		return self::urlStructure($eStructure).'/analyses/planning'.($year ? '/'.$year : '').($category ? '/'.$category : '');
	}

	public static function urlCultivation(Structure $eStructure, string $view, ?string $subView = NULL): string {

		return match($view) {
			'series' => self::urlCultivationSeries($eStructure, $subView),
			'forecast' => self::urlCultivationForecast($eStructure),
			'seedling' => self::urlCultivationSeedling($eStructure),
			'soil' => self::urlCultivationSoil($eStructure, $subView),
			'sequence' => self::urlCultivationSequences($eStructure),
			'map' => \map\PlanUi::urlView($eStructure),
			'library' => self::urlIntelligenceCropPlan($eStructure)
		};

	}

	public static function urlCultivationSeries(Structure $eStructure, ?string $view = NULL, ?int $season = NULL): string {

		$view ??= $eStructure->getView('viewSeries');

		return self::urlStructure($eStructure).'/series'.($season ? '/'.$season : '').'?view='.$view;

	}

	// La 3D du plan de culture a son adresse à elle, hors de `viewSeries` : l'ouvrir ne change pas la vue où le menu ramène
	public static function urlCultivationScene(Structure $eStructure, ?int $season = NULL): string {

		return self::urlStructure($eStructure).'/series-3d'.($season ? '/'.$season : '');

	}

	public static function urlCultivationForecast(Structure $eStructure, ?int $season = NULL): string {

		return self::urlStructure($eStructure).'/previsionnel'.($season ? '/'.$season : '');

	}

	public static function urlCultivationForecastSold(Structure $eStructure, ?int $season = NULL): string {

		return self::urlStructure($eStructure).'/previsionnel-realise'.($season ? '/'.$season : '');

	}

	public static function urlCultivationSeedling(Structure $eStructure, ?int $season = NULL): string {

		return self::urlStructure($eStructure).'/semences-plants'.($season ? '/'.$season : '');

	}

	// Pas sous /semences-plants : `/semences-plants/{season}` prendrait `pepiniere` pour une saison
	public static function urlCultivationNursery(Structure $eStructure, ?int $season = NULL): string {

		return self::urlStructure($eStructure).'/pepiniere'.($season ? '/'.$season : '');

	}

	public static function urlCultivationSoil(Structure $eStructure, ?string $view = NULL, ?int $season = NULL): string {

		$view ??= $eStructure->getView('viewSoil');

		return match($view) {
			Member::PLAN => self::urlSoil($eStructure, $season),
			Member::GARDEN => self::urlSoil($eStructure, $season),
			Member::ROTATION => self::urlHistory($eStructure, $season),
		};

	}

	public static function urlCultivationSequences(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/itineraires';
	}


	public static function urlSoil(Structure $eStructure, ?int $season = NULL): string {
		return self::urlStructure($eStructure).'/assolement'.($season ? '/'.$season : '');
	}

	public static function urlHistory(Structure $eStructure, ?int $season = NULL): string {
		return self::urlStructure($eStructure).'/rotation'.($season ? '/'.$season : '');
	}

	public static function urlSelling(Structure $eStructure, string $view): string {

		return match($view) {
			'sale' => self::urlSellingSales($eStructure),
			'invoice' => self::urlSellingInvoices($eStructure),
			'shop' => self::urlSellingShop($eStructure),
			'amap' => \amap\ListUi::url($eStructure),
			'product' => self::urlSellingProducts($eStructure),
			'basket' => self::urlSellingBaskets($eStructure),
			'stock' => self::urlSellingStock($eStructure),
			'catalog' => self::urlSellingCatalog($eStructure),
			'wallet' => self::urlSellingCustomersWallet($eStructure),
			'pass' => self::urlSellingPasses($eStructure),
			'customer' => self::urlSellingCustomers($eStructure),
			'market' => self::urlSellingMarket($eStructure),
		};

	}

	public static function urlSellingBaskets(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/paniers';
	}

	public static function urlSellingStock(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/stocks';
	}

	public static function urlSellingInvoices(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/factures';
	}

	public static function urlSellingProducts(Structure $eStructure, ?string $view = NULL): string {

		$view ??= $eStructure->getView('viewSellingProducts');

		return match($view) {
			Member::PRODUCT => self::urlSellingProductsAll($eStructure),
			Member::CATEGORY => self::urlSellingProductsCategories($eStructure),
		};

	}

	public static function urlSellingProductsAll(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/produits';
	}

	public static function urlSellingProductsCategories(Structure $eStructure): string {
		return '/product/category:manage?structure='.$eStructure['id'];
	}

	public static function urlSellingCustomers(Structure $eStructure, ?string $view = NULL): string {

		// Ni les cagnottes, ni les groupes, ni les pages d'un type, que les tuiles des catégories ont remplacées, ne sont
		// retenus comme vue des clients, mais une adhésion peut encore porter la valeur écrite avant
		$view ??= match($eStructure->getView('viewSellingCustomers')) {
			Member::WALLET, Member::GROUP, Member::CUSTOMER_PRO, Member::CUSTOMER_PRIVATE => Member::CUSTOMER,
			default => $eStructure->getView('viewSellingCustomers')
		};

		return match($view) {
			Member::CUSTOMER => self::urlSellingCustomersAll($eStructure),
			Member::GROUP => \selling\CustomerGroupUi::url($eStructure),
			Member::WALLET => self::urlSellingCustomersWallet($eStructure),
		};

	}

	public static function urlSellingCustomersAll(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/clients';
	}

	public static function urlSellingCustomersWallet(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/cagnottes';
	}

	public static function urlSellingPasses(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/abonnements';
	}

	public static function urlSellingSales(Structure $eStructure, ?string $view = NULL): string {

		$view ??= $eStructure->getView('viewSellingSales');

		return match($view) {
			Member::SALE => self::urlSellingSalesAll($eStructure),
			Member::SALE_PRIVATE => self::urlSellingSalesPrivate($eStructure),
			Member::SALE_PRO => self::urlSellingSalesPro($eStructure),
			Member::PURCHASE => self::urlSellingPurchases($eStructure),
			Member::LABEL => self::urlSellingSalesLabel($eStructure),
			Member::ARCHIVES => self::urlSellingSalesArchives($eStructure),
		};

	}

	public static function urlSellingSalesAll(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/ventes';
	}

	public static function urlSellingSalesPrivate(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/ventes/particuliers';
	}

	public static function urlSellingSalesPro(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/ventes/professionnels';
	}

	public static function urlSellingPurchases(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/achats';
	}

	public static function urlSellingMarket(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/caisse';
	}

	public static function urlSellingSalesInvoice(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/factures';
	}

	public static function urlSellingSalesLabel(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/etiquettes';
	}

	public static function urlSellingSalesArchives(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/archives';
	}

	public static function urlSellingShop(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/boutiques';
	}

	public static function urlSellingCatalog(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/catalogues';
	}

	public static function urlCommunications(Structure $eStructure, string $view, ?string $subView = NULL): string {

		return match($view) {
			'website' => self::urlCommunicationsWebsite($eStructure),
			'mailing' => self::urlCommunicationsMailing($eStructure, $subView),
			default => self::urlCommunicationsWebsite($eStructure),
		};

	}

	public static function urlCommunicationsWebsite(Structure $eStructure): string {
		return '/website/manage?id='.$eStructure['id'];
	}

	public static function urlCommunicationsMailing(Structure $eStructure, ?string $view = NULL, ?int $season = NULL): string {

		$view ??= $eStructure->getView('viewMailingCategory');

		// Les campagnes sont un écran de la vente, absent d'une installation sans commercialisation
		if($view === Member::CAMPAIGN and StructureSetting::hasCommercialisationApp() === FALSE) {
			$view = Member::CONTACT;
		}

		return match($view) {
			Member::CAMPAIGN => self::urlCommunicationsCampaign($eStructure),
			Member::CONTACT => self::urlCommunicationsContact($eStructure),
		};

	}

	public static function urlCommunicationsCampaign(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/campagnes';
	}

	public static function urlCommunicationsContact(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/contacts';
	}

	public static function urlAnalyzeReport(Structure $eStructure, ?int $season = NULL): string {
		return self::urlStructure($eStructure).'/analyses/rapports'.($season ? '/'.$season : '');
	}

	public static function urlIntelligenceCropPlan(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/bibliotheque';
	}

	public static function urlIntelligenceVariety(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/varietes';
	}

	public static function urlIntelligenceVarietyCriteria(Structure $eStructure): string {
		return self::urlIntelligenceVariety($eStructure).'/criteres';
	}

	public static function urlIntelligenceVarietyRating(Structure $eStructure): string {
		return self::urlIntelligenceVariety($eStructure).'/voter';
	}

	public static function urlAnalyzeProduction(Structure $eStructure, string $view = 'cultivation'): string {

		return match($view) {
			'working-time' => self::urlAnalyzeWorkingTime($eStructure),
			'cultivation' => self::urlAnalyzeCultivation($eStructure)
		};

	}

	public static function urlAnalyzeCommercialisation(Structure $eStructure, string $view = 'sales'): string {

		return match($view) {
			'report' => self::urlAnalyzeReport($eStructure),
			'sales' => self::urlAnalyzeSelling($eStructure),
			'quotation' => \quotation\QuotationUi::urlView($eStructure),
		};

	}

	public static function urlAnalyzeAccounting(Structure $eStructure, string $view = \overview\AnalysisLib::TAB_RESULT): string {
		return self::urlBase($eStructure).'/analyses/comptabilite/'.$view;
	}

	public static function urlAnalyzeSelling(Structure $eStructure, ?int $year = NULL, ?string $category = NULL): string {
		return self::urlStructure($eStructure).'/analyses/ventes'.($year ? '/'.$year : '').($category ? '/'.$category : '');
	}

	public static function urlAnalyzeCultivation(Structure $eStructure, ?int $season = NULL, ?string $category = NULL): string {
		return self::urlStructure($eStructure).'/analyses/cultures'.($season ? '/'.$season : '').($category ? '/'.$category : '');
	}

	public static function urlSettingsProduction(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/configuration/production';
	}

	public static function urlSettingsFeatures(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/fonctionnalites';
	}

	/** Une AMAP règle ses distributions sur sa page Paramètres, avec le reste. */
	public static function urlSettingsCommercialisation(Structure $eStructure): string {
		return $eStructure->isAmap() ? self::urlAmapSettings($eStructure) : self::urlStructure($eStructure).'/configuration/commercialisation';
	}

	/**
	 * La page Paramètres d'une AMAP, qu'apporte son package. Elle ne se demande que pour une AMAP, les
	 * appelants et la route posant `isAmap()`.
	 */
	public static function urlAmapSettings(Structure $eStructure): string {
		return \amap\ConfigurationUi::urlFeatures($eStructure);
	}

	public static function urlPaymentStripe(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/configuration/stripe';
	}

	public static function urlPaymentSumup(Structure $eStructure): string {
		return self::urlStructure($eStructure).'/configuration/sumup';
	}

	public static function urlSettingsAccounting(Structure $eStructure, ?\financialYear\FinancialYear $eFinancialYear = NULL): string {
		return self::urlFinancialYear($eFinancialYear, $eStructure).'/configuration/accounting';
	}

	// Sans plateforme, l'accueil de la structure, comme urlInvoicingOnboarding()
	public static function urlSettingsInvoicing(Structure $eStructure): string {
		return \invoicing\PlatformUi::url($eStructure) ?? self::urlBase($eStructure);
	}

	public static function urlCash(\cash\Register $eRegister = new \cash\Register(), Structure $eStructure = new Structure()): string {
		return self::urlBase($eStructure).'/cahier-de-caisse'.($eRegister->notEmpty() ? '?register='.$eRegister['id'] : '');
	}

	public static function urlProofs(Structure $eStructure = new Structure()): string {
		return self::urlBase($eStructure).'/justificatifs';
	}

	public static function urlFinancialYear(?\financialYear\FinancialYear $eFinancialYear = NULL, Structure $eStructure = new Structure()): string {

		if($eStructure->empty()) {
			$eStructure = Structure::getConnected();
		}

		$eFinancialYear ??= $eStructure['eFinancialYear'] ?? NULL;

		if($eFinancialYear === NULL) {
			$financialYearViewed = $eStructure->getViewCached('viewAccountingYear');
		} else {
			$financialYearViewed = $eFinancialYear->empty() ? NULL : $eFinancialYear['id'];
		}

		$url =  self::urlBase($eStructure);

		if($financialYearViewed !== NULL) {
			$url .= '/exercice/'.$financialYearViewed;
		}

		return $url;

	}

	public static function urlConnected(string $url, Structure $eStructure = new Structure()): string {

		if($eStructure->empty()) {
			$eStructure = Structure::getConnected();
		}

		return $url.'?structure='.$eStructure['id'];

	}

	/**
	 * La dernière étape de la création, « Par quoi voulez-vous commencer ? » : une affiche de démarrage dont les
	 * pastilles mènent aux entrées du catalogue, et dont le socle porte la communauté et les aides agricoles.
	 * Planche « communaute-l-bienvenue-allege » (piste B, l'affiche, validée le 14/12/2026).
	 */
	public function getStarted(Structure $eStructure): string {

		\Asset::css('main', 'onboarding.css');

		$pills = [];

		foreach($this->getStartedFeaturesInPage($eStructure) as $feature) {

			// Une entrée peut ne pas s'adresser à cette ferme : `display` le dit, et son absence vaut
			// « toujours ». La condition vit avec l'entrée qu'elle gouverne plutôt que dans cette boucle,
			// où elle s'en éloignerait au premier ajout.
			if(($feature['display'] ?? TRUE) === FALSE) {
				continue;
			}

			$pills[] = [$feature['icon'], $feature['goal'], '', $feature['domain'], $feature['url']];

		}

		$h = '<div class="onboarding">';

			$h .= '<div class="onboarding-panel onboarding-panel-plain onboarding-panel-question">';
				$h .= '<div class="onboarding-steps">';

					$h .= StructureProducerUi::getCreateProgress(NULL, 4);

					$h .= '<div class="onboarding-step is-current">';

						// Qui crée sa ferme parce qu'une AMAP l'invite à la livrer est venu pour cela : l'invitation
						// passe devant tout ce que le logiciel sait faire d'autre. `cInvite` et `amapJoin` ne se
						// posent qu'avec l'application (`StructureLib::loadStart()`).
						if(StructureSetting::hasCommercialisationApp()) {
							foreach($eStructure['cInvite'] as $eInvite) {
								$h .= new \amap\ProducerUi()->getStartedInvitation($eInvite, $eStructure);
							}
						}

						$h .= \main\DesignUi::getStartPoster(
							title: s("Bienvenue sur {siteName} !"),
							word: s("Bienvenue"),
							content: \main\DesignUi::getVignette('div', self::getLogo($eStructure, '2.5rem'), '<b>'.encode($eStructure['name']).'</b>').'<p>'.s("Par quoi voulez-vous commencer&nbsp;?").'</p>',
							friend: 'abeille',
							pills: $pills,
							tools: $this->getStartedLinks($eStructure),
							toolsLayout: 'cards'
						);

						if(StructureSetting::hasCommercialisationApp()) {
							$h .= new \amap\ProducerUi()->getStartedJoin($eStructure);
						}

						$h .= '<div class="onboarding-footer">';
							$h .= '<div class="onboarding-footer-side">';
								// Sans commercialisation/, absent de la version publique, les ventes n'ont pas d'écran
								$h .= '<a href="'.($eStructure->acceptCommercialisation() ? self::urlSellingSales($eStructure) : self::url($eStructure)).'" class="btn btn-outline-primary">'.s("Passer cette étape").'</a>';
							$h .= '</div>';
						$h .= '</div>';

					$h .= '</div>';

				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les cartes du socle de l'affiche : la communauté quand elle se promeut au compte (`hasCommunity`, posé par
	 * `StructureLib::loadStart()`), les aides agricoles quand l'installation les porte. Chaque carte s'écrit comme un
	 * outil de `DesignUi::getStartPoster()`, l'adresse en cinquième case.
	 */
	public function getStartedLinks(Structure $eStructure): array {

		$links = [];

		if($eStructure['hasCommunity']) {
			$links[] = [\Asset::svg('main', 'friends/personnes.svg'), s("La communauté"), s("Posez vos questions et lisez celles des autres membres."), 'friend', \main\ForumUi::url('home')];
		}

		if(StructureSetting::hasAidPackage()) {
			$links[] = [\Asset::svg('main', 'friends/pieces.svg'), s("Aides agricoles"), s("Trouvez les aides de votre département, leurs conditions et les pièces à fournir."), 'friend', self::getObserverEntries('getAidUrls', $eStructure)['tool']];
		}

		return $links;

	}

	/**
	 * Ce qu'on propose, dans l'ordre où on le propose.
	 *
	 * Les relevés de prix ne sont offerts qu'aux productions qu'ils savent coter : les ouvrir à
	 * un éleveur l'enverrait sur un écran vide, la synthèse publique lui montre de
	 * quoi il s'agit sans rien lui demander.
	 *
	 * La boutique, les factures et la caisse ne s'offrent jamais sans commercialisation/, absent de la
	 * version publique, où leurs écrans n'existent pas.
	 *
	 * La facturation électronique et la comptabilité sortent de la liste sans accounting/, au lieu de
	 * prendre `display` : la liste est construite en entier avant d'être filtrée, et `urlOverview()`
	 * lit l'exercice de la comptabilité.
	 *
	 * `goal` nomme l'entrée par ce que la structure veut faire, sur la grille de l'accueil du compte.
	 */
	/**
	 * Les entrées de « Par quoi voulez-vous commencer ? ». L'ordre du catalogue est aussi celui de
	 * l'accueil du compte : seule cette page fait passer le plan de culture devant, pour qui cultive.
	 */
	public function getStartedFeaturesInPage(Structure $eStructure): array {

		$features = $this->getStartedFeatures($eStructure);

		if($eStructure['hasCrop']) {
			$features = array_merge(
				array_filter($features, fn(array $feature) => $feature['name'] === 'planning'),
				array_filter($features, fn(array $feature) => $feature['name'] !== 'planning')
			);
		}

		return $features;

	}

	public function getStartedFeatures(Structure $eStructure): array {

		return [
			[
				'name' => 'shop',
				'icon' => 'cart',
				'domain' => 'commercialisation',
				'title' => s("Vendez en ligne"),
				'goal' => s("Boutiques en ligne"),
				'text' => s("Créez une boutique, enregistrez votre gamme de produits, vos points de livraison et vos modes de règlement."),
				'url' => self::urlSellingShop($eStructure),
				'display' => $eStructure->acceptCommercialisation(),
			],
			[
				'name' => 'invoice',
				'icon' => 'receipt',
				'domain' => 'commercialisation',
				'title' => s("Facturez vos clients"),
				'goal' => s("Gérer mes ventes"),
				'text' => s("Enregistrez vos commandes, éditez devis, bons de livraison et factures, envoyez-les par e-mail."),
				'url' => self::urlSellingSalesAll($eStructure),
				'display' => $eStructure->acceptCommercialisation(),
			],
			...(StructureSetting::hasAccountingApp() ? [
				[
					'name' => 'pdp',
					// Une icône et non le logo de la réforme : réduit à la taille d'une pastille,
					// il n'est plus lisible et ne se reconnaît pas. La case de l'accueil du compte,
					// plus grande, porte le logo (`image`).
					'icon' => 'file-earmark-text',
					'image' => \Asset::image('main', 'facturation-electronique-logo.png'),
					'domain' => 'commercialisation',
					'title' => s("Passez à la facturation électronique"),
					'goal' => s("Facturation électronique"),
					'text' => s("Recevez les factures de vos fournisseurs, envoyez les vôtres, gérez votre e-reporting."),
					'url' => self::urlInvoicingOnboarding($eStructure),
				],
			] : []),
			[
				'name' => 'market',
				'icon' => 'cash-register',
				'domain' => 'commercialisation',
				'title' => s("Tenez votre caisse sur les marchés"),
				'goal' => s("Vendre au marché"),
				'text' => s("Enregistrez vos ventes au marché, éditez des tickets, sachez ce que vous avez vendu en fin de journée."),
				'url' => self::urlSellingMarket($eStructure),
				'display' => $eStructure->acceptCommercialisation(),
			],
			...(StructureSetting::hasAccountingApp() ? [
				[
					'name' => 'accounting',
					'icon' => 'piggy-bank',
					'domain' => 'accounting',
					'title' => s("Tenez votre comptabilité"),
					'goal' => s("Faire ma comptabilité"),
					'text' => s("Un livre des recettes, ou une comptabilité complète jusqu'au bilan, avec l'import bancaire et la TVA."),
					// Sans condition sur la ferme : une ferme dont la comptabilité n'est pas ouverte est
					// redirigée par le produit vers « Découvrir la comptabilité », et l'URL tient
					// sans exercice comptable.
					'url' => self::urlOverview($eStructure),
				],
			] : []),
			[
				'name' => 'planning',
				'icon' => 'leaf',
				'domain' => 'production',
				'title' => s("Planifiez vos cultures"),
				'goal' => s("Planifier mes cultures"),
				'text' => s("Plan de culture ou d'assolement, planning de travail hebdomadaire et suivi du temps de travail."),
				'url' => \map\PlanUi::url($eStructure),
			],
			[
				'name' => 'quotation',
				'icon' => 'graph-up',
				'domain' => 'commercialisation',
				'title' => s("Relevés de prix"),
				'goal' => s("Situer mes prix"),
				'text' => s("Comparez vos prix à ceux des autres producteurs, par produit et par région, et voyez où vous vous situez."),
				'url' => $eStructure->acceptQuotation() ? \quotation\QuotationUi::url($eStructure) : NULL,
				// Les relevés de prix ne cotent que du végétal : proposée à un éleveur, l'entrée
				// mènerait à un écran qui la refuse.
				'display' => $eStructure->acceptQuotation(),
			],
			[
				'name' => 'website',
				'icon' => 'megaphone',
				'domain' => 'settings',
				'title' => s("Créez votre site internet"),
				'goal' => s("Créer mon site internet"),
				'text' => s("Autant de pages et de photos que vous voulez, avec votre nom de domaine si vous en avez un."),
				'url' => self::urlCommunicationsWebsite($eStructure),
			],
		];

	}

	/**
	 * La page de création d'un groupe ou d'une AMAP ouverte par un compte que son rôle en écarte
	 * (`User::acceptCreateCommunityNetwork()`, `acceptCreateCommunityEducation()`, `acceptCreateAmap()`) : elle dit à qui la
	 * création est ouverte, et mène au profil du compte sans promettre que le changer suffise.
	 */
	public function getCreateRefused(Structure $eStructure): string {

		$h = '<div class="util-block-info">';
			$h .= \Asset::icon('lock-fill', ['class' => 'util-block-icon']);
			// Les rôles se nomment comme Mon compte les nomme (`main/main/view/account.v.php`).
			$one = self::getClass($eStructure)::getText($eStructure, 'one');
			$h .= '<h3>'.match($eStructure['type']) {
				Structure::AMAP => s("Seul un compte de producteur ou de client crée {value}", $one),
				Structure::COMMUNITY => match($eStructure['communityType']) {
					Structure::NETWORK => s("Seul un compte de conseiller ou de formateur crée {value}", $one),
					Structure::EDUCATION => s("Seul un compte de formateur crée {value}", $one)
				}
			}.'</h3>';
			if(\user\UserSetting::$accountOpen) {
				$h .= '<p><a href="/main/account">'.s("Changer de profil").'</a></p>';
			}
		$h .= '</div>';

		return $h;

	}

	public function create(Structure $eStructure): \Panel {

		if($eStructure->isProducer()) {
			return new StructureProducerUi()->create($eStructure);
		}

		return new \Panel(
			id: 'panel-structure-create',
			title: self::getInstance($eStructure)->getCreateTitle($eStructure),
			body: $this->getCreate($eStructure)
		);

	}

	public function getCreate(Structure $eStructure): string {

		if($eStructure->isProducer()) {
			return new StructureProducerUi()->getCreate($eStructure);
		}

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/structure:doCreate', ['id' => 'structure-create', 'autocomplete' => 'off']);

			$h .= self::getInstance($eStructure)->getCreateForm($form, $eStructure);

		$h .= $form->close();

		return $h;

	}

	public function createShop(Structure $eStructure): \Panel {

		$uiStructure = self::getInstance($eStructure);

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/structure/structure:doCreate', ['id' => 'structure-create', 'autocomplete' => 'off']);

			$h .= $uiStructure->getCreateForm($form, $eStructure);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-structure-create',
			title: $uiStructure->getCreateTitle($eStructure),
			body: $h
		);

	}

	public function updateLegal(Structure $eStructure, ?string $origin, array $defaults): \Panel {

		return new \Panel(
			id: 'panel-structure-update-legal',
			title: s("Informations requises pour continuer"),
			body: $this->getLegalForm($eStructure, origin: $origin, defaults: $defaults)
		);

	}

	/**
	 * La place de l'avertissement qui dit ce que l'adresse saisie fera de la TVA des produits
	 * (`structure:vatZone`), remplie à chaque changement du code postal ou du pays.
	 */
	protected function getVatZoneWarning(): string {
		return '<div id="structure-vat-zone"></div>';
	}

	/**
	 * `$origin` nomme l'écran qui ouvre le formulaire, et le code fermé n'y ajoute ses champs que pour celui qui
	 * en a besoin (`StructureLib::getLegalDefaults()`, `buildLegal()`). Sans `$origin`, le formulaire ne porte que
	 * les informations légales de la structure.
	 */
	public function getLegalForm(Structure $eStructure, bool $onlyCountry = FALSE, ?string $origin = NULL, array $defaults = []): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/structure:'.($onlyCountry ? 'doUpdateCountry' : 'doUpdateLegal'), ['autocomplete' => 'off', 'class' => 'structure-legal-form']);

			if($onlyCountry) {
				$h .= '<h3>'.s("Pour commencer").'</h3>';
			}

			$h .= \main\DesignUi::getCallout(
				'info',
				($onlyCountry ?
					s("Nous avons besoin que vous confirmiez définitivement le pays de votre structure pour continuer.") :
					s("Nous avons besoin que vous fournissiez les informations légales de votre structure pour continuer.")
				).'<br/>'.s("La conformité réglementaire de {siteName} n'est assurée que pour la FRANCE.")
			);

			$h .= $form->hidden('id', $eStructure['id']);
			$h .= $form->hidden('verifiedCountry', TRUE);

			if($origin !== NULL) {
				$h .= $form->hidden('origin', $origin);
			}
			$h .= $form->asteriskInfo();

			$legalCountryAttribute = fn(\util\FormUi $form, Structure $e) => [
				'group' => is_array(\user\Country::form()),
				'onchange' => 'Structure.changeLegalCountry(this);',
			];

			if($eStructure->isVerifiedCountry()) {

				$h .= $form->group(
					s("Pays du siège social"),
					'<b>'.\user\Country::ask($eStructure['legalCountry'])['name'].'</b>',
				);

			} else {

				\Asset::js('main', 'place.js');

				$h .= $form->dynamicGroup($eStructure, 'legalCountry', function($d) use ($legalCountryAttribute) {
					$d->attributes = $legalCountryAttribute;
				});
			}

			if($onlyCountry === FALSE) {

				if(StructureSetting::$legalOpen === FALSE) {
					$h .= self::getLegalIdentityReadOnly($form, $eStructure);
				} else if($eStructure->isFrance()) {
					$h .= $form->dynamicGroup($eStructure, 'siret*');
				}

				if($origin !== NULL and StructureSetting::hasSubscriptionPackage()) {
					$h .= implode('', self::getObserverEntries('getLegalFields', $form, $eStructure, $origin, $defaults));
				}

				if(StructureSetting::$legalOpen === FALSE) {
					$h .= $form->dynamicGroup($eStructure, 'legalCategory*');
				} else {

					$eStructure['legalName'] ??= $eStructure['name'];

					$h .= $form->dynamicGroup($eStructure, 'legalName*');
					$h .= $form->dynamicGroup($eStructure, 'legalCategory*');
					$h .= $form->addressGroup(s("Adresse du siège social").\util\FormUi::asterisk(), 'legal', $eStructure, ['country' => FALSE]);
					$h .= $this->getVatZoneWarning();

				}

			}

			$confirm = $eStructure->isVerifiedCountry() ? [] : ['data-confirm' => s("Le choix du pays est définitif et vous ne pourrez plus le modifier pour {this}. Validez-vous votre choix ?", ['this' => self::getText($eStructure, 'this')])];

			$h .= $form->group(
				content: $form->submit(s("Valider"), $confirm)
			);

		$h .= $form->close();

		return $h;

	}

	public function getConsentDataForm(Structure $eStructure): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/structure:doUpdateConsentData', ['autocomplete' => 'off']);

			$h .= '<h3>'.s("Pour commencer").'</h3>';

			$h .= '<div class="util-block-info">';
				$h .= \Asset::icon('people-fill', ['class' => 'util-block-icon']);
				$h .= s("Cette page est basée sur l'échange de données entre les producteurs et les productrices qui utilisent {siteName}.<br/>Nous avons besoin que vous donniez votre accord à {siteName} pour partager les données anonymisées de votre ferme.");
			$h .= '</div>';

			$h .= $this->updateConsentData($eStructure);

			$h .= '<p>'.s("Vous pourrez changer d'avis à tout moment depuis les paramètres de la ferme.").'</p>';

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le paramétrage d'une ferme ou d'une AMAP. Celui d'un groupe se range en onglets
	 * (`StructureCommunityUi::getUpdateTabs()`).
	 */
	public function update(Structure $eStructure): string {
		return $this->getUpdateAdministrative($eStructure);
	}

	/**
	 * Ce que rend `Structure::getLegalMissing()`, dit en mots : « le SIRET, le nom et l'adresse », dans l'ordre
	 * du formulaire qui les demande.
	 */
	public static function getLegalMissingList(array $missing): string {

		$labels = [];

		foreach([
			'siret' => s("le SIRET"),
			'legalName' => s("le nom"),
			'legalCity' => s("l'adresse"),
		] as $property => $label) {
			if(in_array($property, $missing, TRUE)) {
				$labels[] = $label;
			}
		}

		$last = array_pop($labels);

		return ($labels === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $labels), 'last' => $last]);

	}

	/**
	 * L'identité légale en lecture, là où elle ne se règle pas sur place (`StructureSetting::$legalOpen`) : ici et à
	 * l'écran 1 de la comptabilité.
	 */
	public static function getLegalIdentityReadOnly(\util\FormUi $form, Structure $eStructure): string {

		$h = '';

		if($eStructure->isFrance()) {
			$h .= $form->group(self::p('siret')->label, encode($eStructure['siret']));
		}

		$h .= $form->group(self::p('legalName')->label, encode($eStructure['legalName']));
		$h .= $form->group(s("Adresse du siège social"), $eStructure->getLegalAddress('html'));

		return $h;

	}

	public static function getProducerTypeReadOnly(\util\FormUi $form, Structure $eStructure): string {

		if(
			$eStructure['creation'] !== Structure::DUPLICATION or
			$eStructure['producerType'] === Structure::REAL
		) {
			return '';
		}

		$value = '<b>'.self::p('producerType')->displayValues[$eStructure['producerType']].'</b>';

		if($eStructure['producerType'] === Structure::TEST) {
			$value .= \util\FormUi::info(s("Cette ferme a été dupliquée à partir d'une autre ferme et restera toujours une ferme de test."));
		}

		return $form->group(self::p('producerType')->label, $value);

	}

	/** Les profils d'une structure de producteur, chacun un lien vers le panneau de ses informations. */
	public static function getProducerTypeDecks(Structure $eStructure): string {

		// La ferme de test ne se propose qu'à qui en a déjà une : elle sert à essayer sans risque à
		// côté de la sienne, et elle n'a rien à dire de l'activité de celui qui arrive.
		$producerTypes = $eStructure['isFirst'] ?
			array_values(array_diff(StructureSetting::PRODUCER_TYPES_CHOSEN, [Structure::TEST])) :
			StructureSetting::PRODUCER_TYPES_CHOSEN;

		$h = '<div class="util-cards util-cards-1">';

			foreach($producerTypes as $producerType) {

				[$icon, $domain] = match($producerType) {
					Structure::REAL => ['house-door', 'production'],
					Structure::TEST => ['tools', 'settings'],
					Structure::LEARNER => ['book', 'accounting'],
					Structure::INSTALLATION => ['signpost-split', 'commercialisation'],
				};

				$h .= '<a href="'.StructureProducerUi::urlCreate($eStructure, $producerType).'" class="util-deck util-deck-lg">';
					$h .= \main\DesignUi::getDeckHead($icon, $domain, self::p('producerType')->values[$producerType], self::getProducerTypeText($producerType), 'chevron-right');
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que désigne la catégorie, en une phrase, sous son nom.
	 *
	 * Le **nom** de chaque catégorie vit dans le describer, point unique employé aussi par l'admin
	 * et par les écrans qui l'affichent sans la proposer. Cette phrase-ci ne sert qu'au formulaire
	 * qui fait choisir, et n'a donc rien à y faire.
	 */
	private static function getProducerTypeText(string $producerType): string {

		return match($producerType) {
			Structure::REAL => s("Je produis, je vends et je veux utiliser {siteName} pour mon activité."),
			Structure::TEST => s("Je veux découvrir ou essayer {siteName} avec une ferme de test."),
			Structure::INSTALLATION => s("Je prépare une installation qui n'a pas encore commencé."),
			Structure::LEARNER => s("J'utilise {siteName} dans le cadre d'une formation agricole."),
		};

	}

	/**
	 * La même catégorie, dite comme un état et non comme une intention.
	 *
	 * Les phrases ci-dessus servent les decks de l'inscription, où l'on choisit ce qu'on vient faire ;
	 * le bouton radio ne sert que sur une structure qui existe déjà, et l'équipe l'y lit autant que le
	 * propriétaire (planche du panneau, Q2 B).
	 */
	private static function getProducerTypeState(string $producerType): string {

		return match($producerType) {
			Structure::REAL => s("Ma ferme est en production."),
			Structure::TEST => s("Ma ferme sert à essayer le produit."),
			Structure::INSTALLATION => s("Ma ferme n'a pas encore commencé à produire."),
			Structure::LEARNER => s("Ma ferme sert à une formation agricole."),
		};

	}

	/**
	 * Les liens qui qualifient tout le paramétrage d'un groupe, dans la bande de l'écran. Une ferme
	 * trouve ses clés d'API dans le menu de ses réglages, qu'un groupe n'a pas : c'est son seul
	 * chemin vers elles.
	 *
	 * Un groupe de formation range l'administration et la participation sous le même onglet,
	 * « Paramétrage », qui mène son administrateur à la première (`StructureEducationUi::getSettingsItems()`) :
	 * la bande mène de l'une à l'autre.
	 */
	public function getUpdateTools(Structure $eStructure): string {

		$h = '';

		if($eStructure->isEducation() and $eStructure->canParticipate()) {
			$h .= '<a href="'.StructureUi::urlCommunityProfile($eStructure).'" class="btn btn-outline-secondary">'.\Asset::icon('person-fill').' '.s("Profil").'</a>';
		}

		// L'horloge de l'historique se lit seule, quand le profil, seul, se lirait comme le compte de la
		// personne : c'est elle qui perd son libellé au téléphone (décidé le 2026-11-15).
		if(StructureSetting::hasAccountingApp()) {
			$h .= '<a href="'.StructureUi::urlConnected('/historique', $eStructure).'" class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('clock-history', s("Historique")).'</a>';
		}

		if($eStructure->acceptApi() and $eStructure->canManageApi()) {
			$h .= '<a href="'.StructureUi::urlStructureApi($eStructure).'" class="btn btn-outline-secondary">'.\Asset::icon('plug-fill').' '.s("Intégrations").'</a>';
		}

		// Les sous-groupes ont leur page, que leur fonctionnalité ouvre : éteinte, un lien qui
		// laisse ouvert le geste qu'elle ferme n'éteint rien.
		if($eStructure->acceptCommunityFeature('hasCommunitySections')) {
			$h .= '<a href="'.StructureUi::urlCommunitySections($eStructure).'" class="btn btn-outline-secondary">'.\Asset::icon('diagram-3').' '.StructureUi::getText($eStructure, 'section', 2).'</a>';
		}

		return $h;

	}

	/**
	 * Le retour de la participation vers l'administration, pour l'administrateur d'un groupe de
	 * formation (`getUpdateTools()`). Seul dans la bande : sur la participation, elle ne sert qu'au
	 * retour, et les autres liens de `getUpdateTools()` qualifient l'administration.
	 */
	public function getProfileTools(Structure $eStructure): string {
		return '<a href="'.StructureUi::urlStructureGeneral($eStructure).'" class="btn btn-outline-secondary">'.\Asset::icon('gear-fill').' '.StructureUi::getSettingsGeneralName($eStructure).'</a>';
	}

	public function getUpdateAdministrative(Structure $eStructure): string {

		$form = new \util\FormUi();

		$h = '';

		// Un groupe porte ces liens dans la bande de son écran (`getUpdateTools()`).
		if(
			$eStructure->isCommunity() === FALSE and
			StructureSetting::hasAccountingApp()
		) {
			$h .= '<div class="text-end mb-1"><a href="'.StructureUi::urlConnected('/historique', $eStructure).'">'.s("Historique").'</a></div>';
		}

		$h .= $form->openAjax('/structure/structure:doUpdate', ['id' => 'structure-update', 'autocomplete' => 'off']);

			$h .= $form->hidden('id', $eStructure['id']);

			if($eStructure->acceptLogo()) {
				$h .= $form->group(
					(self::p('logo')->label)($eStructure),
					new \media\StructureLogoUi()->getCamera($eStructure, size: '10rem')
				);
			}

			// Le bandeau se règle à côté du logo, où se règle l'identité visible du collectif, et
			// n'existe que pour un groupe ou une AMAP : une ferme n'a pas de bande à couvrir.
			if(
				($eStructure->isCommunity() or $eStructure->isAmap()) and
				$eStructure->acceptBanner()
			) {
				$h .= $form->group(
					(self::p('banner')->label)($eStructure),
					new \media\StructureBannerUi()->getCamera($eStructure, width: '32rem', height: 'auto')
				);
			}

			$h .= $form->dynamicGroup($eStructure, 'name');

			if($eStructure->acceptGroupQuotationSetting()) {
				$h .= $form->dynamicGroup($eStructure->community(), 'fqn');
			}

			$h .= $form->dynamicGroup($eStructure, 'legalEmail');

			if(
				$eStructure->isLegal() and
				$eStructure->acceptDocuments()
			) {
				$h .= $form->dynamicGroup($eStructure, 'phone');
			}

			if($eStructure->acceptUpdateProducerType()) {

				$h .= $form->dynamicGroup($eStructure, 'producerType*');

			} else {

				$h .= self::getProducerTypeReadOnly($form, $eStructure);

			}

			if(
				$eStructure->isLegal() and
				$eStructure->isVerifiedCountry()
			) {

				$h .= $form->group(
					s("Pays du siège social"),
					'<b>'.\user\Country::ask($eStructure['legalCountry'])['name'].'</b>'
				);

				if($eStructure->isLegalInfo() and StructureSetting::$legalOpen === FALSE) {

					$h .= self::getLegalIdentityReadOnly($form, $eStructure);
					$h .= $form->dynamicGroup($eStructure, 'legalCategory');

				} else if($eStructure->isLegalInfo()) {

					if($eStructure->isFrance()) {
						$h .= $form->dynamicGroup($eStructure, 'siret');
					}

					$h .= $form->dynamicGroup($eStructure, 'legalName');
					$h .= $form->addressGroup(s("Adresse du siège social"), 'legal', $eStructure, ['country' => FALSE]);
					$h .= $this->getVatZoneWarning();
					$h .= $form->dynamicGroup($eStructure, 'legalCategory');

				}

			} else {
				$h .= $form->dynamicGroup($eStructure, 'legalCountry');
			}

			if($eStructure->acceptCommunityDepartments()) {
				$h .= $form->dynamicGroup($eStructure->community(), 'departments');
			}

			if($eStructure->acceptPresentation()) {
				$h .= $form->dynamicGroups($eStructure, ['description', 'startedAt', 'url']);
			}

			if($eStructure->acceptMarks()) {
				$h .= $this->getMarksFields($form, $eStructure);
			}

			if(
				$eStructure->isLegal() and
				$eStructure->acceptDocuments()
			) {
				$h .= $form->dynamicGroup($eStructure->conf(), 'organicCertifier');
			}

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		if(
			$eStructure->isLegal() === FALSE and
			$eStructure->acceptLegal()
		) {

			$h .= '<h3 class="mt-3 mb-2">'.self::getText($eStructure, 'updateLegal').'</h3>';

			$h .= '<p>';
				$h .= '<a data-ajax="/structure/structure:doEnableLegal" post-id="'.$eStructure['id'].'" data-confirm="'.s("Êtes-vous sûr de vouloir activer la structure juridique pour {value} sur {siteName} ?", encode($eStructure['name'])).'" class="btn btn-outline-primary">'.s("Activer la structure juridique").'</a>';
			$h .= '</p>';

		}

		if($eStructure->isProducer()) {

			$h .= '<h3 id="structure-sharing" class="mt-3 mb-2">'.s("Partage des données").'</h3>';
			$h .= $this->updateConsentData($eStructure);
			$h .= $this->getCommunitiesAttached($eStructure, $eStructure['cStructureCommunityAttached'] ?? new \Collection());

		}

		// Une AMAP fermée reste ouverte à son équipe, qui sert ce qui court (`StructureLib::update()`) :
		// le profil dit qu'elle est fermée, et rien ne la ferme une seconde fois. Une AMAP ouverte se
		// ferme depuis Paramètres, en bas de page.
		if($eStructure->isAmap()) {

			if($eStructure->acceptClose() === FALSE) {
				$h .= '<h3 class="mt-3 mb-2">'.s("L'AMAP est fermée").'</h3>';
				$h .= StructureAmapUi::getClosedLine($eStructure);
			}

			return $h;

		}

		// Un groupe pose ce geste sous le bloc de son profil, et non dedans
		// (`StructureCommunityUi::getUpdateTabs()`).
		if($eStructure->isCommunity()) {
			return $h;
		}

		$h .= $this->getClose($eStructure);

		return $h;

	}

	/** Le geste qui ferme une structure, en bas de son paramétrage, sous son intertitre. */
	public function getClose(Structure $eStructure): string {

		$h = '<h3 class="mt-3 mb-2">'.s("Vous ne souhaitez plus utiliser {siteName} ?").'</h3>';
		$h .= $this->getCloseButtons($eStructure);

		return $h;

	}

	/**
	 * Les boutons seuls, pour la page Paramètres d'une AMAP qui en fait une section à son titre.
	 */
	public function getCloseButtons(Structure $eStructure): string {

		$h = '';

		// Un groupe a son propre panneau de rupture, qui chiffre ce que sa suppression coûte
		// aux fermes et aux membres. Une AMAP a le sien, qui dit ce qu'elle cesse de prendre et ce
		// qu'elle garde. Une ferme garde la confirmation du navigateur : elle ne détache personne,
		// elle n'efface qu'elle-même, et l'abonnement qu'elle perd se dit au-dessus du bouton
		// puis dans la confirmation.
		if($eStructure->isCommunity()) {
			$close = 'href="/structure/community:breakClose?id='.$eStructure['id'].'"';
		} else if($eStructure->isAmap()) {
			$close = 'href="/structure/structure:breakClose?id='.$eStructure['id'].'"';
		} else {

			$h .= implode('', self::getObserverEntries('getCloseWarningEntries', $eStructure));

			$confirm = [
				...self::getObserverEntries('getCloseConfirmEntries', $eStructure),
				s("Êtes-vous sûr de vouloir supprimer toutes les données de {value} ?", encode($eStructure['name'])),
			];
			$close = 'data-ajax="/structure/structure:doClose" post-id="'.$eStructure['id'].'" data-confirm="'.implode("\n\n", $confirm).'"';

		}

		$h .= '<div class="util-buttons">';

			$h .= '<a '.$close.' class="util-button util-button-danger">';

				$h .= '<h4>';
					$h .= self::getText($eStructure, 'delete');
				$h .= '</h4>';
				$h .= \Asset::icon($eStructure->isAmap() ? 'door-closed' : 'trash');

			$h .= '</a>';

		$h .= '</div>';

		return $h;

	}

	protected function updateConsentData(Structure $eStructure): string {

		$h = '<div class="mb-1">';
			$h .= \util\TextUi::switch([
				'id' => 'structure-consent-data',
				'data-ajax' => '/structure/structure:doUpdateConsentData',
				'post-id' => $eStructure['id'],
				'post-consent-data' => $eStructure['consentData'] ? FALSE : TRUE
			], $eStructure['consentData'] === TRUE);
			$h .= '  '.s("Contribuer aux fonctionnalités communautaires et participer à l'amélioration de Ouvretaferme");
		$h .= '</div>';

		if($eStructure->usesAccounting()) {
			$h .= '<p>'.s("Afin de vous proposer des fonctionnalités mieux adaptées à vos pratiques, nous aimerions utiliser certaines de vos données telles que celles liées à vos productions et vos ventes, ainsi que les comptes que vous choisissez pour classer vos factures en comptabilité. Nous n'utilisons que des données agrégées et anonymisées, qui préservent la confidentialité de votre structure.").'</p>';
		} else {
			$h .= '<p>'.s("Afin de vous proposer des fonctionnalités mieux adaptées à vos pratiques, nous aimerions utiliser certaines de vos données telles que celles liées à vos productions et vos ventes. Nous n'utilisons que des données agrégées et anonymisées, qui préservent la confidentialité de votre structure.").'</p>';
		}
		$h .= '<p>'.s("En partageant des données, vous nous aidez à :").'</p>';
		$h .= '<ul>';
			$h .= '<li>'.s("proposer des fonctionnalités communautaires sur {siteName} telles que des plans de culture personnalisés ou des relevés de prix,").'</li>';
			$h .= '<li>'.s("développer, tester et améliorer de nouvelles fonctionnalités").'</li>';
		$h .= '</ul>';

		return $h;

	}

	/**
	 * Les groupes qui lisent la structure, avec le geste qui l'en retire. La carte est celle d'une
	 * application reliée (`ApiKeyUi::getApplication()`), qui fait le même geste. Un groupe privé est
	 * nommé : l'administrateur doit savoir ce qu'il retire (décidé le 2026-11-21).
	 */
	protected function getCommunitiesAttached(Structure $eStructure, \Collection $cStructureCommunity): string {

		if($cStructureCommunity->empty()) {
			return '';
		}

		$h = '<h4>'.s("Groupes").'</h4>';

		$h .= '<div class="util-cards util-cards-1 mb-2">';

			foreach($cStructureCommunity as $eStructureCommunity) {

				$title = encode($eStructureCommunity['name']);

				if($eStructureCommunity['community']->notEmpty() and $eStructureCommunity['community']['visibility'] === Community::PRIVATE) {
					$title .= ' <span class="badge badge-neutral badge-outline">'.s("Privé").'</span>';
				}

				$names = $eStructureCommunity['cUserAffiliation']->makeArray(fn($eUser) => \user\UserUi::name($eUser));

				if($eStructureCommunity['readsProduction'] and $eStructureCommunity['contributes']) {
					$reads = s("Lit votre plan de culture et vos prix pour ses relevés");
				} else if($eStructureCommunity['readsProduction']) {
					$reads = s("Lit votre plan de culture");
				} else if($eStructureCommunity['contributes']) {
					$reads = s("Lit vos prix pour ses relevés");
				} else {
					$reads = '';
				}

				$h .= '<div class="util-deck">';

					$h .= \main\DesignUi::getDeckHeadVisual(
						self::getLogo($eStructureCommunity, '2.5rem', 'util-icon-round'),
						$title,
						s("Rattachée par {value}", ConfigurationUi::getEnumeration($names))
					);

					if($reads !== '') {
						$h .= '<div class="util-deck-band">'.$reads.'</div>';
					}

					$h .= '<div class="util-deck-band util-deck-band-doors">';
						$h .= '<a data-ajax="/structure/structure:doRemoveCommunity" post-id="'.$eStructure['id'].'" post-community="'.$eStructureCommunity['id'].'" data-confirm="'.s("{value} ne lira plus les données de votre structure. Ce qui a déjà été lu ne disparaît pas.", encode($eStructureCommunity['name'])).'" class="btn btn-sm btn-danger-light">'.s("Retirer {of}", ['of' => self::getText($eStructureCommunity, 'of')]).'</a>';
					$h .= '</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le statut bio, dont le groupe porte sous la liste le lien « Ajouter un autre signe de qualité », qui le complète,
	 * puis les autres signes, qui prennent la place du lien une fois cliqué, ou d'office quand l'un d'eux est déjà coché.
	 */
	public function getMarksFields(\util\FormUi $form, \Element $e, string $suffix = ''): string {

		$more = '<label class="util-more structure-marks-open">';
			$more .= s("Ajouter un autre signe de qualité");
			$more .= '<input type="radio" class="hide">';
		$more .= '</label>';

		$h = $this->getOrganicGroup($form, $e, $suffix, $more);

		$h .= $form->group(
			s("Autres signes de qualité"),
			$form->dynamicField($e, 'qualities'.$suffix),
			['data-wrapper' => 'qualities'.$suffix, 'class' => 'structure-marks-other']
		);

		return $h;

	}

	/**
	 * Le statut bio d'une structure est obligatoire (Structure::properties(), étape required), ceux d'un
	 * produit ou d'un article non. $after se pose sous la liste, dans le même groupe.
	 */
	public function getOrganicGroup(\util\FormUi $form, \Element $e, string $suffix = '', string $after = ''): string {

		return $form->group(
			s("Agriculture biologique").($e instanceof Structure ? \util\FormUi::asterisk() : ''),
			$form->dynamicField($e, 'organic'.$suffix, function(\PropertyDescriber $d) {
				$d->values = self::getOrganicChoices();
				$d->attributes = ['class' => 'structure-marks-organic'];
			}).$after,
			['data-wrapper' => 'organic'.$suffix]
		);

	}

	/**
	 * Les entrées qu'un package fermé apporte à un écran public, rangées par leur nom : l'écran décide de
	 * leur place, le package de leur contenu. Sans le package, personne ne répond : l'appelant se garde
	 * par `StructureSetting::hasCommercialisationApp()`, directement ou par un `accept*` qui le porte.
	 */
	public static function getObserverEntries(string $event, mixed ...$arguments): array {
		return array_merge(...self::notify($event, ...$arguments));
	}

	// L'écran qui dit à la structure ce qu'il lui manque pour ouvrir une page fermée, l'accueil sans le package des abonnements.
	public static function getClosedUrl(Structure $eStructure): string {
		return self::getObserverEntries('getClosedUrlEntries', $eStructure)[0] ?? '/';
	}

	// Le nom de la structure dans un écran d'administration, avec ce que StructureLib::fillAdminNames() y a posé.
	public static function getAdminName(Structure $eStructure): string {
		return self::getObserverEntries('getAdminNameEntries', $eStructure)[0] ?? encode($eStructure['name']);
	}

	public function export(Structure $eStructure, int $year, int $yearFirst): string {

		$form = new \util\FormUi();

		$h = '<h3>'.s("Les données annuelles").'</h3>';

		$h .= $form->openAjax('/structure/structure:export', attributes: ['method' => 'get']);
			$h .= '<div class="util-block-search" style="display: flex; column-gap: 1rem">';
				$h .= $form->hidden('id', $eStructure['id']);
				$h .= $form->inputGroup(
					$form->addon(s("Année")).
					$form->rangeSelect('year', $eStructure->conf(\map\Configuration::class)['seasonLast'], $yearFirst, -1, $year, ['required' => TRUE])
				);
				$h .= $form->submit(s("Valider"));
			$h .= '</div>';
		$h .= $form->close();

		$h .= '<div class="util-cards util-cards-2 mb-2">';

			if($eStructure->acceptCultivation()) {

				$h .= \main\DesignUi::getDeckEntry('/series/csv:exportCultivations?id='.$eStructure['id'].'&year='.$year, 'journals', 'production', s("Exporter le plan de culture"), download: TRUE);
				$h .= \main\DesignUi::getDeckEntry('/series/csv:exportSoil?id='.$eStructure['id'].'&year='.$year, 'map', 'production', s("Exporter le plan d'assolement"), download: TRUE);
				$h .= \main\DesignUi::getDeckEntry('/map/csv:exportPlan?id='.$eStructure['id'].'&year='.$year, 'bounding-box', 'production', s("Exporter le plan de la ferme"), download: TRUE);
				$h .= \main\DesignUi::getDeckEntry('/series/csv:exportTimesheet?id='.$eStructure['id'].'&year='.$year, 'clock', 'production', s("Exporter le temps de travail"), download: TRUE);
				$h .= \main\DesignUi::getDeckEntry('/series/csv:exportTasks?id='.$eStructure['id'].'&year='.$year, 'calendar3', 'production', s("Exporter les interventions"), download: TRUE);
				$h .= \main\DesignUi::getDeckEntry('/series/csv:exportHarvests?id='.$eStructure['id'].'&year='.$year, 'basket2-fill', 'production', s("Exporter les récoltes"), download: TRUE);

			}

			$hasCommercialisation = StructureSetting::hasCommercialisationApp();

			if($hasCommercialisation) {
				$h .= \main\DesignUi::getDeckEntry('/selling/csv:exportSales?id='.$eStructure['id'].'&year='.$year, 'piggy-bank', 'commercialisation', s("Exporter les ventes"), download: TRUE);
				$h .= \main\DesignUi::getDeckEntry('/selling/csv:exportItems?id='.$eStructure['id'].'&year='.$year, 'boxes', 'commercialisation', s("Exporter les articles vendus"), download: TRUE);
				$h .= \main\DesignUi::getDeckEntry('/selling/csv:exportInvoices?id='.$eStructure['id'].'&year='.$year, 'receipt', 'commercialisation', s("Exporter les factures"), download: TRUE);
			}

			if(StructureSetting::hasAccountingApp()) {

				if($eStructure->conf(Feature::class)['hasPdp']) {
					$h .= \main\DesignUi::getDeckEntry(self::urlConnected('/invoicing/csv:exportInvoicings', $eStructure).'&year='.$year, 'receipt-cutoff', 'accounting', s("Exporter les factures électroniques"), download: TRUE);
				}

				$h .= \main\DesignUi::getDeckEntry(self::urlConnected('/cash/csv:exportCashes').'&year='.$year, 'journal-text', 'accounting', s("Exporter les cahiers de caisse"), download: TRUE);

			}

		$h .= '</div>';

		$h .= '<h3>'.s("Les données complètes").'</h3>';

		$h .= '<div class="util-cards util-cards-2">';

			$h .= \main\DesignUi::getDeckEntry('/product/csv:exportProducts?id='.$eStructure['id'], 'box', 'commercialisation', s("Exporter les produits"), download: TRUE);

			// Le fichier suit le format de l'import des clients, qui ne connaît ni les points de vente ni les clients désactivés
			// (`CsvLib::getCustomers()`) : il ne les porte donc pas, et l'entrée le dit.
			if($hasCommercialisation) {
				$h .= \main\DesignUi::getDeckEntry('/selling/csv:exportCustomers?id='.$eStructure['id'], 'people-fill', 'commercialisation', s("Exporter les clients"), s("Les particuliers et les professionnels activés, au format de l'import"), download: TRUE);
			}

		$h .= '</div>';

		return $h;

	}

	public function import(Structure $eStructure): string {

		$h = '';

		$h .= '<h3>'.s("Commercialisation").'</h3>';

		$h .= '<div class="util-cards util-cards-2 mb-2">';

			$h .= \main\DesignUi::getDeckEntry('/product/csv:importProducts?id='.$eStructure['id'], 'box', 'commercialisation', s("Importer des produits"));

			if(StructureSetting::hasCommercialisationApp()) {
				$h .= \main\DesignUi::getDeckEntry('/selling/csv:importCustomers?id='.$eStructure['id'], 'people-fill', 'commercialisation', s("Importer des clients"));
				$h .= \main\DesignUi::getDeckEntry('/selling/csv:importPrices?id='.$eStructure['id'], 'cash-coin', 'commercialisation', s("Importer des prix"));
			}

		$h .= '</div>';

		if($eStructure->acceptCultivation()) {

			$h .= '<h3>'.s("Production").'</h3>';

			$h .= '<div class="util-cards util-cards-2 mb-2">';

				$h .= \main\DesignUi::getDeckEntry('/series/csv:importCultivations?id='.$eStructure['id'], 'journals', 'production', s("Importer un plan de culture"), s("Compatible Qrop / Brinjel"));

			$h .= '</div>';

		}

		// La carte suit la page qu'elle ouvre : la liste des tiers, avec ou sans comptabilité quand la structure a la
		// plateforme agréée, et le droit d'en créer.
		if(
			StructureSetting::hasAccountingApp() and
			$eStructure->canManageAccounting() and
			($eStructure->conf(Feature::class)['hasPdp'] or $eStructure->hasAccounting())
		) {

			$h .= '<h3>'.s("Comptabilité").'</h3>';

			$h .= '<div class="util-cards util-cards-2">';
				$h .= \main\DesignUi::getDeckEntry(self::urlConnected('/thirdParty/csv:importThirdParties', $eStructure), 'person-rolodex', 'accounting', s("Importer des tiers"));
			$h .= '</div>';

		}

		return $h;

	}

	public static function getSelectedFinancialYear(Structure $eStructure, bool $withCloseDate = FALSE): string {

		$eFinancialYearSelected = $eStructure['eFinancialYear'];

		$h = '<div class="hide-lateral-up" style="margin-bottom: 0.25rem">';
			if($withCloseDate and $eFinancialYearSelected['status'] === \financialYear\FinancialYear::CLOSE) {
				$h .= s("Exercice {value}, clos le {date}", [
					'value' => $eFinancialYearSelected->getLabel(),
					'date' => \util\DateUi::numeric($eFinancialYearSelected['closeDate'], \util\DateUi::DATE),
				]);
			} else {
				$h .= MenuUi::getFinancialYearLabel($eFinancialYearSelected->getLabel(), $eFinancialYearSelected->isCashReceipts());
			}
			if($eFinancialYearSelected['status'] === \financialYear\FinancialYear::CLOSE) {
				$h .= '  '.\Asset::icon('lock-fill');
			}
		$h .= '</div>';

		return $h;

	}

	public function getSeason(Structure $eStructure, \Closure $url, int $selectedSeason): string {

		$seasons = [];

		for($season = $eStructure->conf(\map\Configuration::class)['seasonLast']; $season >= $eStructure->conf(\map\Configuration::class)['seasonFirst']; $season--) {
			$seasons[] = [
				'url' => $url($season),
				'label' => s("Saison {year}", ['year' => $season]),
				'selected' => ($season === $selectedSeason)
			];
		}

		return new \main\DesignUi()->getSeason(s("Saison {year}", ['year' => $selectedSeason]), $seasons, $this->getSeasonsMore($eStructure));

	}

	protected function getSeasonsMore(Structure $eStructure): array {

		// ⚠️ Ajouter ou retirer une saison écrit la configuration, que
		// `Configuration::canRead()` réserve à `canManage()`. Sans cette garde, un simple
		// observateur, sur n'importe quelle ferme et pas seulement une ferme école, se voyait
		// proposer deux liens que l'action refuse. Défaut antérieur au chantier, révélé par le
		// premier lecteur qui n'est membre de rien.
		if(OTF_DEMO or $eStructure->canManage() === FALSE) {
			return [];
		}

		$eConfiguration = $eStructure->conf(\map\Configuration::class);

		$newLast = $eConfiguration['seasonLast'] + 1;
		$newFirst = $eConfiguration['seasonFirst'] - 1;

		$post = fn(string $action, int $increment) => [
			'data-ajax' => '/map/configuration:'.$action,
			'post-structure' => $eStructure['id'],
			'post-id' => $eConfiguration['id'],
			'post-increment' => $increment
		];

		$more = [];

		// Au-delà de dix ans, l'action refuse la saison suivante : le menu ne la propose pas
		// (`#convention-geste-impossible`, page /design).
		if($newLast <= \Clock::year() + 10) {
			$more[] = [NULL, s("Ajouter la saison {year}", ['year' => $newLast]), $post('doSeasonLast', 1)];
		}

		$more[] = [NULL, s("Ajouter la saison {year}", ['year' => $newFirst]), $post('doSeasonFirst', -1)];

		return $more;

	}

	public function getSettingsCommercialisation(Structure $eStructure): string {

		// L'écran mène à des pages que seule l'application apporte.
		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return '';
		}

		$h = '<div class="util-cards util-cards-2">';

			if($eStructure->canManage()) {

				if(
					$eStructure->isLegal() and
					$eStructure->isVerifiedCountry() and
					$eStructure->acceptDocuments()
				) {
					// Les documents portent aussi leur envoi par e-mail, un autre geste que le formulaire.
					$h .= \main\DesignUi::getDeckEntry('/selling/configuration:updateDocuments?id='.$eStructure['id'], 'journal', 'commercialisation', s("Devis, bons de livraison et factures"), s("Les coordonnées, le détail des articles, les mentions et les textes des documents"));
				}

				$h .= \main\DesignUi::getDeckEntry('/selling/configuration:updateCommercialisation?id='.$eStructure['id'], 'printer', 'commercialisation', s("L'export des commandes en PDF"), s("Le nombre de commandes par page et leur tri"), edit: TRUE);
				$h .= \main\DesignUi::getDeckEntry('/shop/point:manage?structure='.$eStructure['id'], 'truck', 'commercialisation', s("Les modes de livraison"), s("Les points de retrait et les livraisons proposés aux clients"));

				$h .= \main\DesignUi::getDeckEntry('/structure/configuration:updateEmail?id='.$eStructure->conf()['id'], 'envelope', 'commercialisation', s("Les e-mails"), s("La personnalisation des messages envoyés aux clients et leur heure d'envoi"), edit: TRUE);

				if($eStructure->isLegal()) {

					if($eStructure->acceptUnits()) {
						$h .= \main\DesignUi::getDeckEntry('/product/unit:manage?structure='.$eStructure['id'], 'receipt', 'commercialisation', s("Les unités de vente"), s("Les unités dans lesquelles les produits sont vendus"));
					}

					if($eStructure->acceptPaymentSettings()) {
						$h .= \main\DesignUi::getDeckEntry('/payment/method:manage?structure='.$eStructure['id'], 'cash-coin', 'commercialisation', s("Les modes de règlement"), s("Les moyens de paiement que vous acceptez"));
						$h .= \main\DesignUi::getDeckEntry(self::urlPaymentStripe($eStructure), 'stripe', 'commercialisation', s("Stripe"), s("Le paiement par carte dans vos boutiques en ligne et par lien de paiement"));
						$h .= '<a href="'.self::urlPaymentSumup($eStructure).'" class="util-deck">'.\main\DesignUi::getDeckHeadVisual('<div class="util-icon util-icon-round util-icon-commercialisation">'.\payment\PartnerUi::getLogo(\payment\Link::SUMUP).'</div>', s("SumUp"), s("Le paiement par carte en ligne et sur votre TPE SumUp Solo"), 'chevron-right').'</a>';
					}

					if(
						$eStructure->isVerifiedCountry() and
						$eStructure->acceptWalletSettings()
					) {
						$h .= \main\DesignUi::getDeckEntry('/selling/configuration:updateWallet?id='.$eStructure['id'], 'wallet', 'commercialisation', s("Les cagnottes"), s("Leur paramétrage pour les clients et le rechargement en ligne"), edit: TRUE);
					}

				}

			}

			// Sans comptabilité, la route mène à la présentation du module et non au formulaire.
			if($eStructure->acceptAccounting()) {
				$h .= \main\DesignUi::getDeckEntry('/company/configuration:updatePreaccounting?id='.$eStructure['id'], 'file-spreadsheet', 'accounting', s("Précomptabilité"), s("Les numéros de compte affectés aux ventes et aux frais de livraison"), edit: $eStructure->hasAccounting());
			}

		$h .= '</div>';

		return $h;

	}

	public function getSettingsProduction(Structure $eStructure): string {

		$h = '';
		$h .= new SystemUi()->display($eStructure, $eStructure->system(), $eStructure['cProduction']);

		// L'interrupteur de la production est sur la page Fonctionnalités. Éteinte, la page ne garde que la fiche des
		// productions, où mène encore « Compléter ma fiche » (`Profile.u.php`).
		if($eStructure->conf(Feature::class)['production']) {

			$h .= '<br/>';
			$h .= '<h2>'.s("Paramétrage").'</h2>';

			$h .= '<div class="util-cards util-cards-2">';

				$h .= \main\DesignUi::getDeckEntry('/map/configuration:updateCrop?structure='.$eStructure['id'].'&id='.$eStructure->conf(\map\Configuration::class)['id'], 'gear-fill', 'production', s("Les cultures"), s("Les dimensions des planches, la durée des rotations et la saisie des horaires"), edit: TRUE);
				$h .= \main\DesignUi::getDeckEntry(\plant\PlantUi::urlManage($eStructure), 'flower3', 'production', s("Les espèces"), s("Le référentiel des espèces cultivées"));
				$h .= \main\DesignUi::getDeckEntry('/work/action:manage?structure='.$eStructure['id'], 'list-task', 'production', s("Les interventions"), s("Les actions réalisées sur les cultures"));
				$h .= \main\DesignUi::getDeckEntry('/work/tool:manage?structure='.$eStructure['id'], 'hammer', 'production', s("Le matériel"), s("Les outils et équipements mobilisés par les interventions"));
				$h .= \main\DesignUi::getDeckEntry('/work/tool:manage?structure='.$eStructure['id'].'&routineName=fertilizer', 'stars', 'production', s("Les intrants"), s("Les fertilisants et leur composition"));
				$h .= \main\DesignUi::getDeckEntry(\work\ToolUi::urlManage($eStructure, 'phyto'), 'capsule', 'production', s("Les produits de traitement"), s("Les produits phytosanitaires, leur dose et leur volume de bouillie par défaut"));
				$h .= \main\DesignUi::getDeckEntry('/work/supplier:manage?structure='.$eStructure['id'], 'buildings', 'production', s("Les fournisseurs de semences et plants"), s("Les fournisseurs auprès desquels vous achetez semences et plants"));

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Les entrées qui ne sont pas un univers, mais une porte à ouvrir au même titre que Production,
	 * Vente ou Gestion, plutôt qu'un encart d'annonce : ce qui se présentait comme une nouveauté à lire
	 * est devenu une entrée.
	 */
	public static function getOtherDoors(Structure $eStructure): array {

		// Une ferme déjà raccordée à la plateforme n'a plus rien à mettre en route : son entrée mène
		// aux factures d'achat, là où arrive ce que ses fournisseurs lui envoient.
		$others = [];

		if(
			$eStructure->acceptInvoicing() and
			$eStructure['type'] === Structure::PRODUCER and
			$eStructure->canManage()
		) {

			$url = $eStructure->conf(Feature::class)['hasPdp']
				? StructureUi::urlInvoicingBuy($eStructure)
				: StructureUi::urlInvoicingOnboarding($eStructure);

			// L'image prend la hauteur du texte : plus haute, elle grandirait la porte au-dessus de ses
			// voisines, en bouton dans la carte comme en jeton sur l'accueil.
			$others[] = ['url' => $url, 'class' => 'btn-light', 'content' => \Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 1em']).' '.s("Facturation électronique")];

		}

		return $others;

	}

	/**
	 * L'aperçu du bandeau d'un groupe, pour le contrôle de téléversement.
	 *
	 * Le ratio d'aperçu est celui de l'image stockée (4:1) et non celui de la bande (9:1) : c'est
	 * l'image qu'on choisit ici, pas le cadre qui la rognera.
	 */
	public static function getBanner(Structure $eStructure, ?string $width = NULL): string {

		$eStructure->expects(['id', 'banner']);

		$class = 'structure-banner-view media-rectangle-view';
		$style = '';

		if($eStructure['banner'] !== NULL) {
			$style .= 'background-image: url('.new \media\StructureBannerUi()->getUrlByElement($eStructure, 'l').');';
		}

		return '<div class="'.$class.'" style="width: '.($width ?? '100%').'; max-width: 100%; height: auto; aspect-ratio: 4; '.$style.'"></div>';

	}

	public static function getMenuUrl(Structure $eStructure, ?string $section): ?string {

		if($eStructure->isCommunity()) {

			$url = self::urlCommunity($eStructure);

		} else {

			$sectionMenu = $eStructure->getMenuSection($section);

			if($sectionMenu === NULL) {
				return NULL;
			}

			$url = $eStructure->getUrl($sectionMenu);

		}

		// La démonstration sert les pages de ses structures, les domaines des boutiques et des réseaux non.
		if(OTF_DEMO) {
			return $url;
		}

		return \main\SiteUi::url($url);

	}

	public static function getDropdownItem(Structure $eStructure, string $url, bool $selected): string {

		$h = '<a href="'.$url.'" data-ajax-navigation="never" class="dropdown-item dropdown-item-icon'.($selected ? ' selected' : '').'">';
			$h .= self::getLogo($eStructure, '1.75rem', image: TRUE);
			$h .= '<span>'.encode($eStructure['name']).'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le logo d'une structure dans l'application : le sien, sinon le dessin de `defaultLogo` sur un
	 * fond à la couleur que la palette des vignettes d'utilisateur tire de son identifiant, pour
	 * qu'elle se reconnaisse d'un écran à l'autre (décidé le 2026-11-13). Hors de l'application, sur
	 * un PDF, un e-mail, l'espace d'un client ou une page publique, c'est `getRealLogo()`.
	 *
	 * `$class` sert aux écrans qui cadrent autrement, et jamais à retoucher `media-rectangle-view` :
	 * son `background-size: contain` sert les logos de tout le produit, dont beaucoup portent un
	 * texte qui ne survit pas à un rognage.
	 *
	 * `$image` pose le logo déposé en `<img>` plutôt qu'en image de fond (`getRealLogo()`).
	 */
	public static function getLogo(Structure $eStructure, string $size, string $class = '', bool $image = FALSE): string {

		$eStructure->expects(['id', 'logo', 'defaultLogo']);

		if($eStructure['logo'] !== NULL) {
			return self::getRealLogo($eStructure, $size, $class, $image);
		}

		$ui = new \media\StructureLogoUi();

		$style = $ui->getSquareCss($size).'; ';
		$style .= '--structure-logo-color: '.\user\UserUi::getDefaultColor($eStructure['id']).'; ';
		$style .= 'background-image: url('.\Asset::getPath('structure', 'logo/'.$eStructure['defaultLogo'].'.svg', 'image').');';

		return '<div class="structure-logo-view structure-logo-default media-rectangle-view '.$class.'" style="'.$style.'"></div>';

	}

	/**
	 * Le logo que la structure a déposé, ou un carré vide : ce qui sort de l'application ne montre
	 * jamais un dessin que la structure n'a pas choisi.
	 *
	 * Avec `$image`, le logo est un `<img>` que `structure-logo-image.js` pose en pixels entiers dans son
	 * carré. Dans le sélecteur de structure, Zen (Firefox) dessine à côté d'un logo qui touche ses bords un
	 * filet qui reprend le bord opposé, en image de fond comme en `<img>` de taille fractionnaire, et le même
	 * logo en pixels entiers reste net (constaté le 2026-11-26).
	 */
	public static function getRealLogo(Structure $eStructure, string $size, string $class = '', bool $image = FALSE): string {

		$eStructure->expects(['id', 'logo']);

		$ui = new \media\StructureLogoUi();

		$class = 'structure-logo-view media-rectangle-view '.$class.' ';
		$style = '';

		if($eStructure['logo'] !== NULL) {

			$format = $ui->convertToFormat($size);
			$url = $ui->getUrlByElement($eStructure, $format);

			if($image) {
				\Asset::js('media', 'structure-logo-image.js');
				return '<div class="'.$class.'" style="'.$ui->getSquareCss($size).'"><img src="'.$url.'" alt="" class="structure-logo-image"/></div>';
			}

			$style .= 'background-image: url('.$url.');';

		}

		return '<div class="'.$class.'" style="'.$ui->getSquareCss($size).'; '.$style.'"></div>';

	}

	public static function getEmailInfo(Structure $eStructure): string {
		return \util\FormUi::info(s("L'e-mail envoyé contiendra toujours le bandeau et la signature que vous avez définis sur la <link>page de configuration des e-mails</link>.", ['link' => '<a href="/structure/configuration:updateEmail?id='.$eStructure->conf()['id'].'" target="_blank">']));
	}

	public static function getNavigation(): string {

		$h = '<span class="h-menu">';
			$h .= \Asset::icon('list');
		$h .= '</span>';

		return $h;

	}

	public static function getAlleyWarning(): string {
		return \util\FormUi::info(\Asset::icon('exclamation-circle').' '.s("Les rendements et la fertilisation sont calculés en intégrant la largeur du passe-pied."));
	}

	public static function getRealServiceInfo(string $message, string $button = ''): string {

		$h = '<div class="util-block-info'.($button === '' ? ' mb-0' : '').'">';
			$h .= \Asset::icon('easel', ['class' => 'util-block-icon']);
			$h .= '<p>'.$message.'</p>';
			$h .= $button;
		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Structure::model()->describer($property, [
			'name' => fn(Structure $e) => self::getText($e, 'propertyName'),
			'isLegal' => fn(Structure $e) => self::getText($e, 'propertyIsLegal'),
			'legalCountry' => s("Pays"),
			'legalName' => s("Raison sociale"),
			'legalEmail' => fn(Structure $e) => self::getText($e, 'propertyLegalEmail'),
			'phone' => s("Téléphone"),
			'legalCategory' => s("Forme juridique"),
			'siret' => s("Numéro d'immatriculation SIRET"),
			'legalPostcode' => s("Code postal"),
			'description' => fn(Structure $e) => self::getText($e, 'propertyPresentation'),
			'startedAt' => s("Année de création"),
			'url' => s("Site internet"),
			'logo' => fn(Structure $e) => self::getText($e, 'propertyLogo'),
			'banner' => fn(Structure $e) => self::getText($e, 'propertyBanner'),
			'profileVisibility' => s("Visibilité de votre ferme dans la communauté"),
			'organic' => s("Agriculture biologique"),
			'qualities' => s("Signes de qualité"),
			'communityType' => s("Type de groupe"),
			'producerType' => s("Catégorie de la ferme"),
		]);

		switch($property) {

			case 'profileVisibility' :

				$d->field = 'radio';
				$d->required = TRUE;

				$membres = '<h4>'.s("Vos groupes et les personnes que vous suivez").'</h4>';
				$membres .= '<p>'.s("Votre fiche n'est lisible que des personnes avec qui vous partagez un groupe, et des membres de la communauté que suit une personne qui gère votre ferme. Chaque groupe décide de ce qu'il en montre.").'</p>';

				$public = '<h4>'.s("Tout le monde").'</h4>';
				$public .= '<p>'.s("Votre nom, votre commune, votre logo et votre présentation deviennent lisibles sans compte. Vos données de production restent réservées à vos groupes : les rendre publiques n'est pas ce que ce réglage fait.").'</p>';

				$personne = '<h4>'.s("Personne").'</h4>';
				$personne .= '<p>'.s("Votre fiche n'est lisible par personne, pas même par les membres de vos groupes. Votre nom reste visible dans les listes où votre ferme apparaît, sans y mener.").'</p>';

				// Du plus ouvert au plus fermé : l'ordre du schéma range PRIVATE avant NONE parce
				// qu'il énumère, celui-ci se lit comme un curseur et c'est ce que la personne règle.
				$d->values = [
					Structure::PUBLIC => $public,
					Structure::MEMBERS => $membres,
					Structure::NONE => $personne
				];

				break;

			case 'producerType' :
				$d->required = TRUE;
				// Les options du bouton radio : une catégorie à afficher sans la proposer va dans
				// `displayValues`, l'étape `producerType.type` refuserait ce choix.
				$d->values = [
					Structure::REAL => s("Producteur installé"),
					Structure::TEST => s("Ferme de test"),
					Structure::LEARNER => s("Ferme d'étudiant"),
					Structure::INSTALLATION => s("Projet d'installation"),
				];

				$d->displayValues = $d->values + [
					Structure::PROJECT => s("Ferme projet d'un groupe"),
					Structure::SCHOOL => s("Ferme école"),
					Structure::TRAINING => s("Structure de formation"),
				];

				$d->displayIcons = [
					Structure::REAL => NULL,
					Structure::TEST => \Asset::icon('tools'),
					Structure::LEARNER => \Asset::icon('book'),
					Structure::INSTALLATION => \Asset::icon('signpost-split'),
					Structure::PROJECT => \Asset::icon('diagram-3'),
					Structure::SCHOOL => \Asset::icon('mortarboard'),
					Structure::TRAINING => \Asset::icon('easel'),
				];

				// `createDynamicField()` exécute la closure liée au describer : `getProducerTypeState()`,
				// privée, n'y est plus accessible et se lit donc ici.
				$radios = [];

				foreach($d->values as $producerType => $label) {
					$radios[$producerType] = '<h4>'.$label.'</h4><p class="mb-0">'.self::getProducerTypeState($producerType).'</p>';
				}

				$d->field = fn(\util\FormUi $form, Structure $e) => $form->radios('producerType', $radios, $e['producerType'], ['required' => TRUE]);
				break;

			case 'communityType' :
				$d->values = [
					Structure::EDUCATION => s("Groupe de formation"),
					Structure::NETWORK => s("Réseau d'accompagnement"),
					Structure::ACCOUNTING => s("Structure comptable"),
				];
				break;

			case 'isLegal' :
				$d->field = 'radio';

				$yes = '<h5>'.s("Oui, le groupement est porté par une structure juridique").'</h5>';
				$yes .= '<ul class="mt-1">';
					$yes .= '<li>'.s("Votre groupement pourra éditer des factures").'</li>';
					$yes .= '<li>'.s("Votre groupement aura accès au module de gestion").'</li>';
					$yes .= '<li>'.s("Ce choix est irrévocable").'</li>';
				$yes .= '</ul>';

				$no = '<h5>'.s("Non, il s'agit d'un groupement informel").'</h5>';
				$no .= '<ul class="mt-1">';
					$no .= '<li>'.s("Votre groupement ne pourra pas éditer de factures").'</li>';
					$no .= '<li>'.s("Votre groupement n'aura pas accès au module de gestion").'</li>';
					$no .= '<li>'.s("Vous pourrez faire évoluer ce choix ultérieurement").'</li>';
				$no .= '</ul>';

				$d->values = [
					TRUE => $yes,
					FALSE => $no
				];
				$d->required = TRUE;

				$d->labelAfter = \util\FormUi::info(s("Indiquez s'il y a une entreprise ou une association derrière votre groupement."));
				break;

			case 'legalEmail' :
				$d->default = fn(Structure $e) => $e->exists() ? $e['legalEmail'] : \user\ConnectionLib::getOnline()['email'];
				$d->attributes = [
					'onfocus' => 'this.select()'
				];
				break;

			case 'phone' :
				$d->prepend = \Asset::icon('telephone');
				break;

			case 'legalCountry' :
				$d->values = fn(Structure $e) => \user\Country::form();
				$d->attributes = fn(\util\FormUi $form, Structure $e) => [
					'group' => is_array(\user\Country::form()),
				];
				$d->required = TRUE;
				break;

			case 'siret' :
				\main\PlaceUi::querySiret($d, 'legal');
				break;

			case 'organic' :
				$d->field = 'select';
				$d->values = self::getOrganic();
				break;

			case 'qualities' :
				$d->values = self::getQualitiesLabels();
				$d->field = fn(\util\FormUi $form, Structure $e) => $form->checkboxes('qualities[]', $d->values, $e['qualities'] ?? [], ['all' => FALSE, 'columns' => 3]);
				break;

			case 'legalCategory':
				$d->field = 'select';
				$d->values = self::getLegalCategories();
				break;

		}

		return $d;

	}

	public static function getLegalCategories(): array {

		$categories = [];

		foreach(StructureSetting::CATEGORIES_JURIDIQUES as $category) {

			$categories[$category] = match($category) {
				StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL => s("Entreprise individuelle"),
				6598 => s("Exploitation agricole à responsabilité limitée (EARL)"),
				StructureSetting::CATEGORIE_GAEC => s("Groupement agricole d'exploitation en commun (GAEC)"),
				5410 => s("SARL"),
				5500 => s("Société Anonyme"),
				5710 => s("SAS"),
				6597 => s("Société civile d'exploitation agricole (SCEA)"),
				6317 => s("Société coopérative agricole (SCA)"),
				2200 => s("Société de fait"),
				2300 => s("Société en participation"),
				6318 => s("Union de sociétés coopératives agricoles"),
				StructureSetting::CATEGORIE_JURIDIQUE_AUTRE => s("Autre structure juridique"),
			};

		}

		return $categories;

	}

}

?>
