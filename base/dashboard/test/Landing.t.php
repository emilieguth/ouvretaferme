<?php
namespace dashboard;

/**
 * L'accueil comme **point d'arrivée** du membre : la section d'entrée, le menu de compte, l'onglet
 * Bureau et la barre du téléphone, des deux côtés du drapeau de l'écran (`$enabled`).
 *
 * `Flag.t.php` tient les routes que le drapeau garde ; ce fichier tient ce qui mène à l'accueil. Les
 * deux suivent le même drapeau depuis que le second, qui réglait l'arrivée à part, est retiré
 * (retours du 01/11/2026) : une structure qui allume la bêta y arrive.
 *
 * Aucune écriture en base : la structure du décor n'est que lue, et le menu de compte est rendu dans le
 * processus du test.
 *
 * Lancement : dev/test package=dashboard file=Landing
 */
class LandingTest extends \Test {

	/** Le décor et non une structure réelle, pour la raison que `Flag.t.php` écrit. */
	const STRUCTURE = \structure\FixtureLib::F1;

	protected \structure\Structure $eStructure;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;
	private \Closure $enabledInitial;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.self::STRUCTURE.' introuvable : monte le décor par dev/test package=structure file=Fixture');
		}

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

		\user\ConnectionLib::setOnline($this->getAdmin());

	}

	/**
	 * L'écran **fermé** pour chaque méthode : celles qui ont besoin de l'autre côté pour prouver qu'elles
	 * savent échouer l'ouvrent elles-mêmes.
	 */
	public function setUp(): void {

		$this->enabledInitial = DashboardSetting::$enabled;

		$this->close();

	}

	public function tearDown(): void {

		DashboardSetting::$enabled = $this->enabledInitial;

	}

	/** Les caches sont des propriétés de processus, que la transaction d'une méthode n'annule pas. */
	public function finalize(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	/**
	 * La section d'arrivée redevient la section par défaut, qui est ce que le produit faisait avant l'accueil.
	 *
	 * L'étalon n'est pas une chaîne écrite à la main mais `getDefaultSection()`, que le drapeau n'a jamais
	 * lu : poser `'production'` ici ferait rougir le fichier le jour où le décor change de droits, pour
	 * une raison qui n'aurait rien à voir avec le drapeau.
	 */
	public function testTheAccessSectionFallsBackToTheDefault(): void {

		$section = $this->eStructure->getDefaultSection();

		$this->assertEquals($section, $this->eStructure->getAccessSection(), "tableau de bord fermé, l'entrée est la section par défaut");
		$this->assertEquals($this->eStructure->getUrl($section), $this->eStructure->getAccessUrl(), "et l'accès mène à la section par défaut");

		$this->open();

		$this->assertEquals('dashboard', $this->eStructure->getAccessSection(), "ouvert, l'accueil prend l'entrée");
		$this->assertEquals('/ferme/'.self::STRUCTURE.'/accueil', $this->eStructure->getAccessUrl(), "et l'accès mène à l'accueil de la structure");

	}

	/** Le menu de compte reprend sa cascade, celle que `Root.php` calculait avant l'accueil. */
	public function testTheMenuSectionFallsBackToItsCascade(): void {

		$section = $this->eStructure->getMenuSection(NULL);

		$this->assertEquals(TRUE, $section !== 'dashboard', "tableau de bord fermé, le menu ne mène pas à l'accueil mais à ".var_export($section, TRUE));
		$this->assertEquals(TRUE, $section !== NULL, "et il mène quelque part : la cascade du menu a repris");

		$this->open();

		$this->assertEquals('dashboard', $this->eStructure->getMenuSection(NULL), "ouvert, le menu mène à l'accueil");

	}

	/**
	 * L'accueil de la structure ne s'offre jamais dans le menu de compte : tableau de bord fermé il n'est
	 * offert nulle part, ouvert c'est l'entrée « Tableau de bord » du groupe que le jeton Bureau ouvre, dans
	 * la colonne comme dans la barre du téléphone : le jeton ne mène plus nulle part de lui-même (L73).
	 * Il se lit donc sur le balisage que le gabarit rend, et non sur une condition recopiée.
	 *
	 * La marque est l'**adresse** de l'accueil et non son libellé : un libellé traduit cesserait de
	 * correspondre sans que rien ne soit cassé, et aucune autre entrée du menu ne porte cette adresse.
	 */
	public function testTheAccountMenuDropsTheStructureHome(): void {

		$url = DashboardUi::url($this->eStructure);

		$this->assertEquals(FALSE, str_contains($this->getUserMenu(), $url), "tableau de bord fermé, le menu de compte n'offre pas l'accueil de la structure");

		$this->open();

		$this->assertEquals(FALSE, str_contains($this->getUserMenu(), $url), "ouvert, il ne l'offre pas davantage");
		$this->assertEquals(0, substr_count($this->invokeTemplate($this->eStructure, 'getStructureSections'), 'href="'.$url.'"'), "le jeton Bureau de la colonne ne l'offre pas de lui-même");
		$this->assertEquals(1, substr_count($this->invokeTemplate($this->eStructure, 'getStructureNav'), 'href="'.$url.'"'), "c'est le groupe Bureau qui l'offre, et le contrôle ci-dessus sait donc voir l'adresse");
		$this->assertEquals(FALSE, str_contains($this->getBar($this->eStructure), 'href="'.$url.'"'), "la barre du téléphone ouvre la feuille du Bureau, dont l'entrée « Tableau de bord » mène à l'accueil");

	}

	/**
	 * La barre du téléphone est posée pour toute structure, tableau de bord ouvert ou non, AMAP ou
	 * producteur sans Pilotage (décidé le 2026-10-11, « ouvre le nouveau menu mobile pour
	 * tout le monde »). Seul son onglet Bureau suit le tableau de bord, parce qu'il est ce qui y mène.
	 *
	 * Aucune structure n'est sans Pilotage aujourd'hui, `hasPilotage()` rendant une constante : le cas
	 * se construit par une classe anonyme, comme dans `Flag.t.php`.
	 */
	public function testTheBarIsForEveryStructure(): void {

		$this->assertEquals(TRUE, str_contains($this->getNav($this->eStructure), '<div class="structure-bar">'), "tableau de bord fermé, la barre est posée");
		$this->assertEquals(FALSE, str_contains($this->getBar($this->eStructure), 'structure-nav-section-home'), "tableau de bord fermé, la barre n'a pas d'onglet Bureau");

		$this->open();

		$this->assertEquals(TRUE, str_contains($this->getBar($this->eStructure), 'structure-nav-section-home'), "ouvert, la barre a l'onglet Bureau : le contrôle ci-dessus sait le voir");

		$eStructureWithoutPilotage = new class($this->eStructure->getArrayCopy()) extends \structure\Structure {

			public function hasPilotage(): bool {
				return FALSE;
			}

		};

		$eStructureAmap = new \structure\Structure(['type' => \structure\Structure::AMAP] + $this->eStructure->getArrayCopy());

		foreach([
			'sans Pilotage' => $eStructureWithoutPilotage,
			'une AMAP' => $eStructureAmap,
		] as $label => $eStructure) {

			$this->assertEquals(FALSE, DashboardSetting::isEnabled($eStructure), $label.", la structure n'arrive pas sur l'accueil");
			$this->assertEquals(TRUE, str_contains($this->getNav($eStructure), '<div class="structure-bar">'), $label.", la barre est posée");
			$this->assertEquals(FALSE, str_contains($this->getBar($eStructure), 'structure-nav-section-home'), $label.", la barre n'a pas d'onglet Bureau");

		}

	}

	/**
	 * `/` rend toujours la liste des structures, tableau de bord ouvert ou fermé (« laisser la page
	 * d'accueil comme actuellement en prod », décidé le 2026-10-06) : le tableau de bord ne
	 * s'atteint que par son adresse et par l'onglet Bureau. Lu sur la vue que la route choisit, par réflexion,
	 * `ViewAction::$path` n'ayant pas d'accesseur.
	 */
	public function testTheIndexRendersTheUpstreamScreen(): void {

		$this->assertEquals(':logged', $this->getIndexView(), "tableau de bord fermé, / rend la liste des structures");

		$this->open();

		$this->assertEquals(':logged', $this->getIndexView(), "ouvert, / rend toujours la liste des structures");

	}

	/**
	 * La ferme en tête de `/` n'est que pour un compte professionnel qui n'a qu'une structure, et cette
	 * structure une ferme : un compte à plusieurs structures garde ses cartes, un groupe seul ou une AMAP
	 * seule n'ont pas de raccourcis à porter. Les raccourcis s'y posent que le tableau de bord soit
	 * ouvert ou non (décidé le 2026-10-30), et seul le bouton du tableau de bord le suit (décidé le
	 * 2026-10-31).
	 */
	public function testTheHomeStructureIsForASingleFarm(): void {

		$this->open();

		$eStructureHome = $this->getHomeStructure('decor.f5.admin@example.org');

		$this->assertEquals(\structure\FixtureLib::F5, $eStructureHome['id'], "une seule ferme, elle est en tête de l'accueil");
		$this->assertEquals(TRUE, $eStructureHome['hasDashboard'], "tableau de bord ouvert, la tuile y mène");
		$this->assertEquals(TRUE, $eStructureHome['shortcuts'] !== [], "l'administrateur d'une ferme a des raccourcis");

		$shortcuts = $eStructureHome['shortcuts'];

		$this->close();

		$eStructureHome = $this->getHomeStructure('decor.f5.admin@example.org');

		$this->assertEquals(\structure\FixtureLib::F5, $eStructureHome['id'], "tableau de bord fermé, la ferme reste en tête");
		$this->assertEquals(FALSE, $eStructureHome['hasDashboard'], "tableau de bord fermé, la tuile n'y mène pas");
		$this->assertEquals(array_keys($shortcuts), array_keys($eStructureHome['shortcuts']), "tableau de bord fermé, les mêmes raccourcis");

		$this->assertEquals(TRUE, $this->getHomeStructure('decor.f1.admin@example.org')->empty(), "plusieurs structures, pas de ferme en tête");
		$this->assertEquals(TRUE, $this->getHomeStructure('decor.g7.admin@example.org')->empty(), "un groupe seul, pas de ferme en tête");
		$this->assertEquals(TRUE, $this->getHomeStructure('decor.a1.referent@example.org')->empty(), "une AMAP seule, pas de ferme en tête");

	}

	private function close(): void {

		DashboardSetting::$enabled = fn(\structure\Structure $eStructure): bool => FALSE;

	}

	private function open(): void {

		DashboardSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

	}

	/**
	 * Le menu de compte rendu par le gabarit d'une structure, celui que le membre ouvre depuis l'accueil.
	 * Il ne porte aucune structure, sur aucun gabarit (décidé le 2026-11-14).
	 */
	private function getUserMenu(): string {

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();
		$data->eUserOnline['eUserAvatar'] = \user\UserAvatarLib::getByUser($data->eUserOnline);
		$data->eStructure = $this->eStructure;
		$data->ccStructureUser = new \Collection();
		$data->hasLearning = FALSE;
		$data->hasCommunityHome = FALSE;

		$template = new \StructureTemplate();
		$template->setData($data);

		$method = new \ReflectionMethod(\RootTemplate::class, 'getUserMenu');

		return $method->invoke($template, $data);

	}

	/** La barre rendue sur la même donnée que le menu de compte. */
	private function getBar(\structure\Structure $eStructure): string {
		return $this->invokeTemplate($eStructure, 'getBar');
	}

	/** La barre du haut du gabarit, qui pose la barre du téléphone à sa suite. */
	private function getNav(\structure\Structure $eStructure): string {
		return $this->invokeTemplate($eStructure, 'getNav');
	}

	private function invokeTemplate(\structure\Structure $eStructure, string $method): string {

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();
		$data->eUserOnline['eUserAvatar'] = \user\UserAvatarLib::getByUser($data->eUserOnline);
		$data->eStructure = $eStructure;
		$data->ccStructureUser = new \Collection();
		$data->nStructureUser = 1;
		$data->hasLearning = FALSE;
		$data->hasCommunityHome = FALSE;
		$data->notificationsUnseen = [];
		$data->isLogged = TRUE;

		$template = new \StructureTemplate();
		$template->setData($data);

		return new \ReflectionMethod(\StructureTemplate::class, $method)->invoke($template);

	}

	/** La vue que la route de `/` choisit, `ViewAction::$path` n'ayant pas d'accesseur. */
	private function getIndexView(): ?string {

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();
		$data->ccStructureUser = \structure\StructureLib::getOnline();
		$data->nStructureUser = $data->ccStructureUser->countByDepth();
		$data->hasCommunityHome = FALSE;

		$action = $this->executeRoute('main/index', 'index', [], withStructure: FALSE, data: $data);

		return new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action);

	}

	/**
	 * La ferme que `/` met en tête pour un compte du décor, la page la posant sur le `$data` que la
	 * vue reçoit.
	 */
	private function getHomeStructure(string $email): \structure\Structure {

		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail($email));

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();
		$data->ccStructureUser = \structure\StructureLib::getOnline();
		$data->nStructureUser = $data->ccStructureUser->countByDepth();
		$data->hasCommunityHome = FALSE;

		$this->executeRoute('main/index', 'index', [], withStructure: FALSE, data: $data);

		\user\ConnectionLib::setOnline($this->getAdmin());

		return $data->eStructureHome;

	}

	/**
	 * Une route jouée par le routeur, et l'action qu'elle lève rendue à l'appelant. Copie du harnais de
	 * `Flag.t.php`, à deux paramètres près : la route de `/` ne porte pas d'identifiant de structure et
	 * demande un `$data` garni.
	 *
	 * La route est **nommée** (son chemin et le fichier de page qui la porte, tels que
	 * `main/route.c.php` les apparie) au lieu d'être cherchée depuis une URL : `Route::$routes`
	 * est garni par la configuration d'une requête HTTP, que le lanceur de tests ne joue pas.
	 */
	private function executeRoute(string $request, string $name, array $arguments, bool $withStructure = TRUE, ?\stdClass $data = NULL): ?\Action {

		if($data === NULL) {
			$data = new \stdClass();
			$data->eUserOnline = \user\ConnectionLib::getOnline();
			$data->hasAvatar = \map\SceneLib::isOpenByStructures(\structure\StructureLib::getOnline());
		}

		if($withStructure) {
			$arguments += ['id' => $this->eStructure['id']];
		}

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $requestInitial] = [$_GET, $_REQUEST];

		try {
			\Page::execute([[$request, $name, $arguments, NULL]], $data);
			return NULL;
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_REQUEST] = [$getInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/**
	 * L'administrateur du décor, un membre réel de la structure de référence : les deux routes valident
	 * `canRead()` sur la structure, et la section d'arrivée se calcule sur un rôle. Un visiteur rendrait
	 * le fichier vert sans rien prouver.
	 *
	 * Il est rechargé sur `User::getSelection()`, qui est ce que le produit pose en ligne
	 * (`ConnectionLib::getFromSession()`) : la route de `/` lit `invoiceCountry` sur l'utilisateur, que la
	 * sélection d'un membre ne porte pas.
	 */
	private function getAdmin(): \user\User {

		foreach(\structure\MemberLib::getByStructure($this->eStructure, index: NULL) as $eMember) {

			if($eMember['role']->notEmpty() and $eMember['role']['admin']) {

				return \user\User::model()
					->select(\user\User::getSelection())
					->whereId($eMember['user'])
					->get();

			}

		}

		throw new \Exception('La structure #'.self::STRUCTURE.' n\'a pas de membre administrateur : monte le décor par dev/test package=structure file=Fixture');

	}

	private static function getMemberCache(): \ReflectionProperty {

		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');

	}

}
?>
