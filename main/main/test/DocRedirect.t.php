<?php
namespace main;

/**
 * Les anciennes adresses de la documentation (`main/main/page/doc.p.php`) mènent à la leçon de l'aide qui
 * en a repris le contenu, ou à `/aide` quand aucune ne l'a repris.
 *
 * Ce qui s'y prouve :
 * 1. chaque adresse de `EXPECTED` est servie par `main/doc` et mène à la leçon attendue, lue par son nom
 *    dans la formation d'aide, ou à `/aide` ; une adresse à ancres sert la page de passage, dont chaque
 *    ancre mène à sa leçon ;
 * 2. une adresse de `HelpUi::ADDRESSES` qu'aucune leçon ne reprend mène à `/aide` ;
 * 3. une navigation ajax suit le renvoi vers la leçon de la page, sans page de passage ;
 * 4. une leçon hors de l'aide n'est pas trouvée, ni aucune sans réseau des tutoriels.
 * 5. sans réseau des tutoriels, au bac à sable, liens et anciennes adresses mènent à l'aide de la production.
 *
 * `EXPECTED` recopie la correspondance arrêtée au lot redirection-doc : les 67 adresses de l'arbre de
 * l'aide, l'ancre `cashflow-attach` et la forme ancienne `/doc/accounting:reconciliate`, avec le nom de
 * chaque leçon tel qu'il est publié : c'est lui qui dit qu'un identifiant de `HelpUi::LESSONS`
 * vise la bonne leçon. L'aide est empruntée à la base, copie de production, où ses identifiants sont ceux
 * de la production ; chaque méthode prouve qu'elle est là avant de s'en servir.
 *
 * Lancement : dev/test package=main file=DocRedirect
 */
class DocRedirectTest extends \Test {

	/**
	 * L'ancienne adresse, ancre comprise, vers le nom de la leçon qui en a repris le contenu, ou NULL
	 * pour `/aide`.
	 */
	const EXPECTED = [
		'/doc/' => NULL,
		'/doc/accounting' => 'Prendre en main le logiciel de comptabilité',
		'/doc/accounting:accrual' => 'La comptabilité d\'engagement',
		'/doc/accounting:ancillary' => 'Déclarer une activité annexe',
		'/doc/accounting:asset' => 'Qu\'est-ce qu\'une immobilisation ?',
		'/doc/accounting:asset#import' => 'Importer ses immobilisations',
		'/doc/accounting:bank' => 'Importer les opérations bancaires',
		'/doc/accounting:bank#cashflow-attach' => 'Rattacher, dissocier ou supprimer des écritures',
		'/doc/accounting:bank#cashflow-manage' => 'Créer des écritures à partir d\'une opération bancaire',
		'/doc/accounting:bank#reconciliate-market' => 'Rapprocher les opérations bancaires',
		'/doc/accounting:cash' => 'Tenir un cahier de caisse',
		'/doc/accounting:import' => 'Générer les écritures des ventes',
		'/doc/accounting:linked' => 'Connecter et relier un cahier Stripe ou SumUp',
		'/doc/accounting:linked#linked-business' => 'Connecter et relier un cahier Stripe ou SumUp',
		'/doc/accounting:linked#linked-market' => 'Ce qui arrive et ce qui est rapproché seul',
		'/doc/accounting:patterns' => 'Qu\'est-ce qu\'une trame ?',
		'/doc/accounting:patterns#apply' => 'Appliquer une trame',
		'/doc/accounting:projection' => NULL,
		'/doc/accounting:proof' => 'Déposer un justificatif',
		'/doc/accounting:receipts' => 'Le livre des recettes pour le micro-BA',
		'/doc/accounting:reconciliate' => 'Rapprocher les opérations bancaires',
		'/doc/accounting:selfConsumption' => 'L\'autoconsommation',
		'/doc/accounting:start' => 'Créer le premier exercice comptable',
		'/doc/accounting:start#istea' => 'Récupérer ses documents comptables depuis ISTEA',
		'/doc/accounting:stripe' => 'Connecter et relier un cahier Stripe ou SumUp',
		'/doc/accounting:vat' => 'Les écritures et les règles de TVA',
		'/doc/accounting:vat#accrual' => 'Déclarer la TVA',
		'/doc/accounting:vat#accrual-purchase' => 'Déclarer la TVA',
		'/doc/amap/adherents' => 'Les adhérents',
		'/doc/amap/adhesions' => 'Les adhésions et la cotisation',
		'/doc/amap/contrats' => 'Les contrats',
		'/doc/amap/demarrer' => 'Démarrer une AMAP',
		'/doc/amap/formulaire' => 'Le formulaire d\'adhésion',
		'/doc/amap/permanences' => 'Les permanences',
		'/doc/amap/producteur' => 'L\'AMAP vue du producteur',
		'/doc/amap/producteurs' => 'Les producteurs et leurs référents',
		'/doc/amap/reglements' => 'Les règlements',
		'/doc/amap/souscriptions' => 'Les souscriptions et les ventes',
		'/doc/communication:website' => 'Créer le site internet de sa structure',
		'/doc/editor' => 'Utiliser l\'éditeur de texte',
		'/doc/hr' => 'Le suivi RH',
		'/doc/import:amapCustomers' => 'Importer des adhérents d\'AMAP',
		'/doc/import:amapCustomersExport' => 'Exporter des adhérents d\'AMAP',
		'/doc/import:customers' => 'Importer des clients',
		'/doc/import:prices' => 'Importer des prix',
		'/doc/import:products' => 'Importer des produits',
		'/doc/import:series' => 'Importer un plan de culture',
		'/doc/import:thirdParties' => 'Importer des tiers',
		'/doc/invoicing:faq' => 'Questions sur la réforme',
		'/doc/invoicing:faqUsage' => 'La facturation électronique au quotidien',
		'/doc/invoicing:start' => 'Utiliser la plateforme agréée proposée par Ouvretaferme',
		'/doc/invoicing:start#refused' => 'Facture électronique refusée ou rejetée',
		'/doc/main:design' => 'Principes ergonomiques',
		'/doc/main:help' => 'Obtenir de l\'aide',
		'/doc/selling:external' => 'À quoi sert l\'import d\'une vente ?',
		'/doc/selling:externalBalance' => 'Importer un ticket de balance',
		'/doc/selling:invoicing' => 'Créer et gérer les factures',
		'/doc/selling:market' => 'À quoi sert la caisse enregistreuse ?',
		'/doc/selling:market#market-reader' => 'Encaisser avec un TPE SumUp Solo',
		'/doc/selling:partner' => 'Connecter Stripe ou SumUp',
		'/doc/selling:partner#partner-wallet' => 'Recharger une cagnotte en ligne',
		'/doc/selling:partner#sumup-connect' => 'Connecter Stripe ou SumUp',
		'/doc/selling:pricing' => 'La gestion des prix',
		'/doc/selling:product' => 'Photos libres de droits',
		'/doc/selling:stripe' => 'Connecter Stripe ou SumUp',
		'/doc/selling:sumup' => 'Connecter Stripe ou SumUp',
		'/doc/selling:wallet' => 'Activer, créditer et utiliser une cagnotte',
		'/doc/shop:settings' => 'Paramétrer une boutique',
		'/doc/shop:shared' => 'Les boutiques collectives',
	];

	private ?string $requestedWithInitial;

	public function setUp(): void {
		$this->requestedWithInitial = \Route::getRequestedWith();
	}

	public function tearDown(): void {
		new \ReflectionProperty(\Route::class, 'requestedWith')->setValue(NULL, $this->requestedWithInitial);
	}

	public function testEveryAddress(): void {

		if($this->assertHelp() === FALSE) {
			return;
		}

		$pages = [];

		foreach(self::EXPECTED as $address => $name) {
			[$page, $anchor] = explode('#', $address, 2) + [1 => ''];
			$pages[$page][$anchor] = $name;
		}

		foreach(\learning\HelpUi::ADDRESSES as $address => $key) {
			if($key === NULL) {
				$pages[$address][''] ??= NULL;
			}
		}

		$names = $this->getNames();

		foreach($pages as $page => $expected) {

			$this->assertEquals('main/doc', \Page::resolve(ltrim($page, '/'), 'GET')[0], $page.' est servie par main/doc');

			[$url, $anchors] = $this->play($page, 'http');

			$this->assertEquals($this->getExpectedUrl($page, '', $expected[''] ?? NULL, $names), $url, $page.' mène à sa leçon');

			$expectedAnchors = array_diff_key($expected, ['' => TRUE]);

			$this->assertEquals(array_keys(\learning\HelpUi::ANCHORS[$page] ?? []), array_keys($anchors), $page.' sert ses ancres, et elles seules');

			foreach($expectedAnchors as $anchor => $name) {
				$this->assertEquals($this->getExpectedUrl($page, $anchor, $name, $names), $anchors[$anchor] ?? NULL, $page.'#'.$anchor.' mène à sa leçon');
			}

		}

		$this->assertEquals([], array_keys(array_diff_key(\learning\HelpUi::ADDRESSES, $pages)), 'chaque adresse de HelpUi::ADDRESSES est éprouvée ici');

	}

	public function testAjaxFollowsThePage(): void {

		if($this->assertHelp() === FALSE) {
			return;
		}

		[$url, $anchors] = $this->play('/doc/accounting:bank', 'ajax');

		$this->assertEquals(\learning\HelpUi::url(\learning\HelpUi::ADDRESSES['/doc/accounting:bank']), $url, 'une navigation ajax suit le renvoi vers la leçon de la page');
		$this->assertEquals([], $anchors, 'sans page de passage');

	}

	public function testOutsideHelp(): void {

		if($this->assertHelp() === FALSE) {
			return;
		}

		$eStructureTutorial = \structure\StructureLib::getById(\learning\LearningSetting::$structureTutorial);

		$eLesson = \learning\Lesson::model()
			->select('id')
			->whereCourse('NOT IN', \learning\CourseLib::applyHelp(\learning\Course::model()->select('id'), $eStructureTutorial)->getSql())
			->get();

		if($this->assertDecorPresent($eLesson->notEmpty(), 'une leçon hors de la formation d\'aide') === FALSE) {
			return;
		}

		$id = \learning\HelpUi::LESSONS['utiliser-editeur'];

		$this->assertEquals([$id], \learning\LessonLib::getHelpIds($eStructureTutorial, [$id, $eLesson['id']]), 'une leçon hors de l\'aide n\'est pas trouvée');
		$this->assertEquals([], \learning\LessonLib::getHelpIds(new \structure\Structure(), [$id]), 'aucune sans réseau des tutoriels');

	}

	/**
	 * Le bac à sable n'a pas de réseau des tutoriels : ses liens d'aide et ses anciennes adresses mènent à
	 * l'aide de la production, sous le même chemin.
	 */
	public function testSandboxLeadsToProduction(): void {

		$structureTutorialInitial = \learning\LearningSetting::$structureTutorial;
		\learning\LearningSetting::$structureTutorial = NULL;

		try {

			$production = \main\MainSetting::$productionOrigin;
			$lesson = fn(string $key) => $production.'/formation/lecon/'.\learning\HelpUi::LESSONS[$key];

			$this->assertEquals($lesson('utiliser-editeur'), \learning\HelpUi::url('utiliser-editeur'), 'un lien d\'aide mène à la leçon de la production');
			// Une clé hors de LESSONS passée par une variable, que DocAddressSentinel ne relève pas comme un lien du produit
			$keyMissing = 'cle-absente';
			$this->assertEquals($production.'/aide', \learning\HelpUi::url($keyMissing), 'une clé absente mène à l\'aide de la production');
			$this->assertEquals($production.'/aide', \learning\HelpUi::urlHome('https://example.org'), 'le lien Aide mène à l\'aide de la production');

			[$url, $anchors] = $this->play('/doc/accounting:bank', 'http');

			$this->assertEquals($lesson(\learning\HelpUi::ADDRESSES['/doc/accounting:bank']), $url, 'une ancienne adresse mène à la leçon de la production');
			$this->assertEquals($lesson('banque-rattacher'), $anchors['cashflow-attach'] ?? NULL, 'son ancre aussi');

			[$url] = $this->play('/doc/', 'http');

			$this->assertEquals($production.'/aide', $url, 'une adresse sans leçon mène à l\'aide de la production');

		} finally {
			\learning\LearningSetting::$structureTutorial = $structureTutorialInitial;
		}

	}

	/**
	 * La formation d'aide publiée du réseau des tutoriels. Une installation sans ce réseau, comme la copie
	 * publique du dépôt, qui reçoit `LearningSetting::STRUCTURE_TUTORIAL` vide (`#[\ClosedSource]`), n'a pas
	 * d'aide à elle : `testSandboxLeadsToProduction()` éprouve ce cas, et les autres rendent la main.
	 */
	private function assertHelp(): bool {

		if(\learning\LearningSetting::$structureTutorial === NULL) {
			return FALSE;
		}

		$eStructureTutorial = \structure\StructureLib::getById(\learning\LearningSetting::$structureTutorial);

		return $this->assertDecorPresent($eStructureTutorial->notEmpty() and \learning\CourseLib::existsHelp($eStructureTutorial), 'la formation d\'aide publiée du réseau des tutoriels');

	}

	/**
	 * La page jouée sous le type de requête donné : l'adresse du renvoi, ou celle de la leçon de la page
	 * et ses ancres pour la page de passage.
	 *
	 * @return array{0: ?string, 1: array<string, string>}
	 */
	private function play(string $page, string $requestedWith): array {

		new \ReflectionProperty(\Route::class, 'requestedWith')->setValue(NULL, $requestedWith);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$data = new \stdClass();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, ltrim($page, '/')), $data);
		} catch(\RedirectAction $action) {
			return [new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), []];
		} catch(\ViewAction) {
			return [$data->url, $data->anchors];
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		$this->assertFail($page.' ne lève aucune action');

		return [NULL, []];

	}

	/**
	 * L'adresse attendue d'une ancre (`''` pour la page) : celle de la leçon que `HelpUi` lui donne, si
	 * cette leçon porte le nom attendu, et `/aide` pour un nom NULL.
	 */
	private function getExpectedUrl(string $page, string $anchor, ?string $name, array $names): ?string {

		if($name === NULL) {
			return '/aide';
		}

		$key = ($anchor === '') ? \learning\HelpUi::ADDRESSES[$page] : (\learning\HelpUi::ANCHORS[$page][$anchor] ?? NULL);
		$id = \learning\HelpUi::LESSONS[$key] ?? NULL;

		$this->assertEquals($name, $names[$id] ?? NULL, $page.($anchor === '' ? '' : '#'.$anchor).' vise la leçon '.$name);

		return \learning\HelpUi::url($key);

	}

	/** Le nom de chaque leçon de `HelpUi::LESSONS`, par identifiant. */
	private function getNames(): array {

		return \learning\Lesson::model()
			->select('id', 'name')
			->whereId('IN', array_values(\learning\HelpUi::LESSONS))
			->getCollection()
			->getColumn('name', 'id');

	}

}
?>
