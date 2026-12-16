<?php
namespace company;

/**
 * Un groupe ou une AMAP sur une page de comptabilité : il n'a jamais de comptabilité ni ne peut en ouvrir une
 * (`Structure::acceptLegal()`), et retrouve son accueil au lieu de la page de découverte ou de l'écran fermé, que
 * le gabarit d'une structure productrice refuse de dessiner pour eux (`StructureTemplate::build()`).
 *
 * Chaque type passe par les trois portes : la découverte et le paramétrage (`company/page/public.p.php`), le
 * démarrage (même fichier, seconde page) et une page de comptabilité, le livre-journal, dont la porte est
 * `StructureLib::validateAccounting()`. Une structure productrice sans comptabilité voit toujours la découverte.
 *
 * L'activation postée (`company/public:doInitialize`) passe par la même ouverture de page que la découverte et le
 * paramétrage, et n'est pas jouée ici : sans la garde, elle crée les tables de la comptabilité dans la base du groupe,
 * et ce `CREATE TABLE` valide la transaction, ce qui laisserait le décor avec une comptabilité en trop.
 *
 * Décor : le réseau G3 (`decor.g3.conseiller@example.org`, conseiller), le groupe de formation G2
 * (`decor.g2.enseignant@example.org`, administrateur), l'AMAP A1 (`decor.a1.referent@example.org`) et la ferme F4
 * (`decor.f4.admin@example.org`), lus et jamais écrits hors de la transaction de `\dev\TransactionTest`, annulée après
 * chaque méthode : la visite datée de l'adhésion (`MemberLib::visit()`) vit dans la base commune. La boutique B1 n'a pas de membre : son type se juge sur l'élément.
 *
 * Lancement : dev/test package=company file=DiscoverType
 */
class DiscoverTypeTest extends \dev\TransactionTest {

	const EMAIL_NETWORK = 'decor.g3.conseiller@example.org';
	const EMAIL_EDUCATION = 'decor.g2.enseignant@example.org';
	const EMAIL_AMAP = 'decor.a1.referent@example.org';
	const EMAIL_PRODUCER = 'decor.f4.admin@example.org';

	/** Chaque page, en `[fichier de page, route]` comme `main/route.c.php` les déclare */
	const PAGES = [
		['company/public', '/comptabilite/decouvrir'],
		['company/public', '/comptabilite/parametrer'],
		['company/public', '/comptabilite/demarrer'],
		['journal/operations', '/journal/livre-journal'],
	];

	private \user\User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Member::model();
	}

	public function init(): void {
		$this->eUserInitial = \user\ConnectionLib::getOnline();
	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	public function testNetworkGoesHome(): void {
		$this->checkGoesHome(\structure\FixtureLib::G3, self::EMAIL_NETWORK, 'le réseau');
	}

	public function testEducationGoesHome(): void {
		$this->checkGoesHome(\structure\FixtureLib::G2, self::EMAIL_EDUCATION, 'le groupe de formation');
	}

	public function testAmapGoesHome(): void {
		$this->checkGoesHome(\structure\FixtureLib::A1, self::EMAIL_AMAP, 'l\'AMAP');
	}

	public function testProducerStillDiscovers(): void {

		$eStructure = $this->getStructure(\structure\FixtureLib::F4);

		if(
			$this->assertDecorPresent($this->connect(self::EMAIL_PRODUCER, $eStructure), 'F4 administrée par '.self::EMAIL_PRODUCER) === FALSE or
			$this->assertDecorPresent($this->hasAccounting($eStructure) === FALSE, 'F4 sans comptabilité') === FALSE
		) {
			return;
		}

		$this->assertEquals(\ViewAction::class, $this->getRedirect($this->executePage('company/public', '/comptabilite/decouvrir', ['structure' => $eStructure['id']])), 'la ferme sans comptabilité voit la découverte');

		$this->assertTrue($eStructure->acceptLegal(), 'une ferme entre en comptabilité');
		$this->assertTrue($this->getStructure(\structure\FixtureLib::B1)->acceptLegal(), 'une boutique aussi');

	}

	private function checkGoesHome(int $structure, string $email, string $label): void {

		$eStructure = $this->getStructure($structure);

		if($this->assertDecorPresent($this->connect($email, $eStructure), $label.' a pour membre '.$email) === FALSE) {
			return;
		}

		$this->assertFalse($eStructure->acceptLegal(), $label.' n\'entre pas en comptabilité');

		$home = $this->getHome($eStructure);

		foreach(self::PAGES as [$request, $route]) {
			$action = $this->executePage($request, $route, ['structure' => $eStructure['id']]);
			$this->assertEquals($home, $this->getRedirect($action), $label.' sur '.$route.' retrouve son accueil');
		}

	}

	private function getStructure(int $structure): \structure\Structure {
		return \structure\StructureLib::getById($structure);
	}

	/** L'accueil où le sélecteur de structure mène, ou celui du compte pour une structure sans section ouverte. */
	private function getHome(\structure\Structure $eStructure): string {
		return \structure\StructureUi::getMenuUrl($eStructure, NULL) ?? '/';
	}

	/** Le compte en ligne, et s'il est bien membre de la structure. */
	private function connect(string $email, \structure\Structure $eStructure): bool {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

		if($eUser->empty()) {
			return FALSE;
		}

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		return $eStructure->isMember();

	}

	private function hasAccounting(\structure\Structure $eStructure): bool {

		return \structure\Feature::model()
			->select('hasAccounting')
			->whereStructure($eStructure)
			->get()['hasAccounting'];

	}

	/** L'adresse d'une redirection, ou la classe de l'action qui n'en est pas une. */
	private function getRedirect(?\Action $action): string {

		if($action instanceof \RedirectAction) {
			return new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action);
		}

		return ($action === NULL) ? 'aucune action' : get_class($action);

	}

	/**
	 * La route jouée sous le compte en ligne, sur le modèle de `MemberVisitorTest::executePage()` : la page se nomme par
	 * son fichier et sa route, une adresse absolue ne se résolvant pas vers une page `get()` depuis la ligne de commande.
	 */
	private function executePage(string $request, string $route, array $input): ?\Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$input = array_map(strval(...), $input);

		[$getInitial, $requestInitial] = [$_GET, $_REQUEST];
		[$_GET, $_REQUEST] = [$input, $input];

		try {
			\Page::execute([[$request, $route, [], NULL]], new \stdClass());
			return NULL;
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_REQUEST] = [$getInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
