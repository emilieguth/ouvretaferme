<?php
namespace structure;

/**
 * Une structure comptable et un réseau partagent leurs écrans et leurs vues, pas leur gabarit : la
 * structure comptable prend la colonne du gabarit d'une ferme (`CommunityTemplate`), le réseau garde
 * son bandeau de collectif (`NetworkTemplate`), décidé le 2026-10-31, et le groupe de formation le
 * prend aussi depuis le 2026-11-10. `CommunityAction::render()` choisit l'un ou l'autre, et
 * chacun refuse dans son `build()` le collectif qui ne lui revient pas, pour qu'une erreur de
 * routage se voie au premier rendu au lieu de peindre un réseau en groupe.
 *
 * L'accueil est joué pour de vrai, la route puis `CommunityAction::render()`, avec une vue qui ne
 * garde que le gabarit reçu. Les gardes sont éprouvées sur le gabarit seul, comme dans
 * `CommunityTemplateViewTest`.
 *
 * Décor : le réseau G3 de `FixtureLib`, dont l'administrateur de F1 est adhérent, le groupe de
 * formation G2 avec son enseignant, et le réseau G4, administré par `decor.c.admin`, qui devient une
 * structure comptable dans la transaction du test : le décor n'en a aucune, et aucun écran n'en crée.
 *
 * Lancement : dev/test package=structure file=CommunityTemplateRoute
 */
class CommunityTemplateRouteTest extends \dev\TransactionTest {

	const MEMBER = 'decor.f1.admin@example.org';
	const TEACHER = 'decor.g2.enseignant@example.org';
	const ACCOUNTANT = 'decor.c.admin@example.org';

	private \user\User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Structure::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

	}

	public function tearDown(): void {

		parent::tearDown();

		\user\ConnectionLib::setOnline($this->eUserInitial);
		$this->forgetMemoization();

	}

	public function testActionChoosesTheTemplate(): void {

		$eStructureNetwork = StructureLib::getById(FixtureLib::G3);
		$eUser = \user\User::model()->select(\user\User::getSelection())->whereEmail(self::MEMBER)->get();
		$eUserAccountant = \user\User::model()->select(\user\User::getSelection())->whereEmail(self::ACCOUNTANT)->get();

		if($this->assertDecorPresent(($eStructureNetwork->isNetwork() and StructureLib::getById(FixtureLib::G4)->isNetwork() and $eUser->notEmpty() and $eUserAccountant->notEmpty()), 'les réseaux G3 et G4, l\'administrateur de F1 et decor.c.admin du décor') === FALSE) {
			return;
		}

		$this->assertEquals(\NetworkTemplate::class, $this->getHomeTemplate($eStructureNetwork, $eUser), 'l\'accueil d\'un réseau se rend sous le gabarit d\'un réseau');
		$this->assertEquals(\CommunityTemplate::class, $this->getHomeTemplate($this->getAccounting(), $eUserAccountant), 'l\'accueil d\'une structure comptable se rend sous le gabarit d\'un groupe');

	}

	public function testEducationTakesTheNetworkTemplate(): void {

		$eStructureEducation = StructureLib::getById(FixtureLib::G2);
		$eUser = \user\User::model()->select(\user\User::getSelection())->whereEmail(self::TEACHER)->get();

		if($this->assertDecorPresent(($eStructureEducation->isEducation() and $eUser->notEmpty()), 'le groupe de formation G2 et son enseignant du décor') === FALSE) {
			return;
		}

		$this->assertEquals(\NetworkTemplate::class, $this->getHomeTemplate($eStructureEducation, $eUser), 'l\'accueil d\'un groupe de formation se rend sous le gabarit d\'un réseau');
		$this->assertTrue(str_contains($this->getRefusal(new \CommunityTemplate(), $eStructureEducation), 'Unexpected community'), 'le gabarit d\'un groupe refuse un groupe de formation');

	}

	public function testTemplatesRefuseTheOtherCollective(): void {

		$eStructureNetwork = StructureLib::getById(FixtureLib::G3);

		if($this->assertDecorPresent(($eStructureNetwork->isNetwork() and StructureLib::getById(FixtureLib::G4)->isNetwork()), 'les réseaux G3 et G4 du décor') === FALSE) {
			return;
		}

		$this->assertTrue(str_contains($this->getRefusal(new \CommunityTemplate(), $eStructureNetwork), 'Unexpected community'), 'le gabarit d\'un groupe refuse un réseau');
		$this->assertTrue(str_contains($this->getRefusal(new \NetworkTemplate(), $this->getAccounting()), 'Unexpected group'), 'le gabarit d\'un réseau refuse une structure comptable');

	}

	/**
	 * Le réseau G4 devenu structure comptable, dans la transaction : hors du Lib et sans `build()`,
	 * le type d'un groupe ne se changeant par aucun écran.
	 */
	private function getAccounting(): Structure {

		// `build()` refuserait ce type, qu'aucun écran ne crée (`Structure::communityType.type`) :
		// la structure comptable n'existe qu'ici, le temps de la transaction.
		Structure::model()->update(new Structure(['id' => FixtureLib::G4]), ['communityType' => Structure::ACCOUNTING]);

		$this->forgetMemoization();

		return StructureLib::getById(FixtureLib::G4);

	}

	/**
	 * La classe du gabarit que l'accueil du collectif reçoit, ou le nom de l'action qui a interrompu la page.
	 */
	private function getHomeTemplate(Structure $eStructure, \user\User $eUser): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [['id' => (string)$eStructure['id']], [], []];

		// Ce que le démarrage de l'application pose avant toute page (`main/Lime.s.php`),
		// et que `Page::execute()` ne rejoue pas.
		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		$view = new class(NULL, fn() => NULL) extends \View {

			public string $template = '';

			public function getContentType(): string {
				return 'text/html';
			}

			public function render(\stdClass $data, ?\Template $template = NULL): void {
				$this->template = $template === NULL ? '' : get_class($template);
			}

		};

		try {
			\Page::execute(\Route::getCompatiblePages('groupe/'.$eStructure['id']), $data);
			$result = 'aucune action';
		} catch(\CommunityAction $action) {
			$action->render($view);
			$result = $view->template;
		} catch(\Action $action) {
			$result = get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			$this->forgetMemoization();
		}

		return $result;

	}

	/**
	 * La trace du refus que `build()` lève sur ce collectif, vide s'il le laisse passer.
	 */
	private function getRefusal(\Template $template, Structure $eStructure): string {

		$data = new \stdClass();
		$data->eStructure = $eStructure;

		$template->setData($data);

		try {
			$template->build(fn() => '');
			return '';
		} catch(\NotExpectedAction $e) {
			// Le message d'une `NotAction` ne vit que dans sa trace de débogage (`NotAction::__construct()`).
			return new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($e);
		}

	}

	/**
	 * La structure connectée et les rôles du membre se mémoïsent dans le processus : chaque statique
	 * reprend sa valeur de départ, comme dans `CommunityDashboardTest::forgetMemoization()`.
	 */
	private function forgetMemoization(): void {

		foreach([Structure::class, ConfigurationLib::class, FeatureLib::class, MemberLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

}
?>
