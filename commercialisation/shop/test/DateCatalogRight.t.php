<?php
namespace shop;

require_once __DIR__.'/../../../base/structure/test/PageReplayFixture.php';
require_once __DIR__.'/ShareFixture.php';

/**
 * Sur une livraison d'une boutique collective, activer ou retirer un catalogue déjà associé revient à qui tient la
 * boutique, et à qui vend ou gère dans la structure du catalogue (décidé le 2026-12-07). Les autres membres voient
 * l'état du catalogue sans pouvoir le changer.
 *
 * Décor : une boutique collective de F2, où F1 et F2 vendent chacune un catalogue associé, et une livraison à venir,
 * posés dans la transaction de chaque méthode. Aucun rôle du décor ne vend sans gérer : le test ouvre la vente à un
 * membre, en mémoire (`connectSeller()`).
 *
 * Lancement : dev/test package=shop file=DateCatalogRight
 */
class DateCatalogRightTest extends \catalog\CatalogFixtureTest {

	use \structure\PageReplayFixture;
	use ShareFixture;

	const STRUCTURE = \structure\FixtureLib::F2;

	const EMAIL_HOLDER = 'decor.f2.admin@example.org';
	const EMAIL_ADMIN = 'decor.f1.admin@example.org';
	const EMAIL_OUTSIDE = 'decor.f4.membre@example.org';

	const EMAILS_MEMBER = [
		'decor.f1.planning@example.org',
		'decor.f1.comptable@example.org',
		'decor.f1.observateur@example.org',
	];

	private \user\User $eUserInitial;
	private \structure\Structure $eStructureProducer;

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function init(): void {

		parent::init();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->eStructureProducer = \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	public function tearDown(): void {

		$this->connect($this->eUserInitial);

		parent::tearDown();

	}

	public function testMemberRefused(): void {

		[$eShop, $eDate, $eCatalog] = $this->createJoined();

		foreach(self::EMAILS_MEMBER as $email) {

			$eUser = $this->connect($this->getUserByEmail($email));

			if($this->assertDecorPresent($this->eStructureProducer->isMember() and $this->eStructureProducer->canWriteSelling() === FALSE, $email.' est membre de F1 sans y vendre') === FALSE) {
				return;
			}

			$this->checkRefused($eUser, $eDate, $eCatalog, $email);
			$this->checkSwitch($eUser, $eShop, $eDate, $eCatalog, FALSE, $email);

		}

	}

	/** Une ferme école ouvre la lecture de ses ventes à tout compte connecté (`Structure::canSelling()`), jamais ce geste. */
	public function testSchoolReaderRefused(): void {

		[$eShop, $eDate, $eCatalog] = $this->createJoined();

		$eUser = $this->connect($this->getUserByEmail(self::EMAILS_MEMBER[0]));

		// Le type se pose en mémoire, sur la structure de l'écran et dans ce que relit celle du catalogue, qui n'a que son id
		$producerTypes = new \ReflectionProperty(\structure\Structure::class, 'producerType');
		$producerTypesInitial = $producerTypes->getValue();
		$producerTypeInitial = $this->eStructureProducer['producerType'];

		$producerTypes->setValue(NULL, [$this->eStructureProducer['id'] => \structure\Structure::SCHOOL] + $producerTypesInitial);
		$this->eStructureProducer['producerType'] = \structure\Structure::SCHOOL;

		try {

			$this->assertTrue($eCatalog['structure']->canSelling(), 'F1 en ferme école ouvre la lecture de ses ventes');

			$this->checkRefused($eUser, $eDate, $eCatalog, 'lecteur d\'une ferme école');
			$this->checkSwitch($eUser, $eShop, $eDate, $eCatalog, FALSE, 'lecteur d\'une ferme école');

		} finally {

			$producerTypes->setValue(NULL, $producerTypesInitial);
			$this->eStructureProducer['producerType'] = $producerTypeInitial;

		}

	}

	public function testSellerServed(): void {

		[$eShop, $eDate, $eCatalog, $eCatalogHolder] = $this->createJoined();

		$eUser = $this->connectSeller(self::EMAILS_MEMBER[0], $this->eStructureProducer);

		if($this->assertDecorPresent($this->eStructureProducer->canWriteSelling() and $this->eStructureProducer->canManage() === FALSE, 'un membre de F1 vend sans la gérer') === FALSE) {
			return;
		}

		$this->checkServed($eUser, $eDate, $eCatalog, 'membre qui vend');
		$this->checkSwitch($eUser, $eShop, $eDate, $eCatalog, TRUE, 'membre qui vend');

		// Vendre dans une structure de la boutique n'ouvre pas le catalogue d'une autre
		$this->checkRefused($eUser, $eDate, $eCatalogHolder, 'membre qui vend, catalogue de F2');
		$this->checkSwitch($eUser, $eShop, $eDate, $eCatalogHolder, FALSE, 'membre qui vend, catalogue de F2');

	}

	public function testManagerServed(): void {

		[$eShop, $eDate, $eCatalog, $eCatalogHolder] = $this->createJoined();

		$eUser = $this->connect($this->getUserByEmail(self::EMAIL_ADMIN));

		$this->checkServed($eUser, $eDate, $eCatalog, 'gérante de F1');
		$this->checkSwitch($eUser, $eShop, $eDate, $eCatalog, TRUE, 'gérante de F1');

		$this->checkRefused($eUser, $eDate, $eCatalogHolder, 'gérante de F1, catalogue de F2');

	}

	/** Qui tient la boutique règle la livraison pour tous ses producteurs, sans être membre de leur structure. */
	public function testHolderServed(): void {

		[$eShop, $eDate, $eCatalog, $eCatalogHolder] = $this->createJoined();

		$eUser = $this->connect($this->getUserByEmail(self::EMAIL_HOLDER));

		if($this->assertDecorPresent($eDate->canWrite() and $this->eStructureProducer->isMember() === FALSE, self::EMAIL_HOLDER.' tient la boutique sans être membre de F1') === FALSE) {
			return;
		}

		foreach([$eCatalog, $eCatalogHolder] as $eCatalogServed) {
			$this->checkServed($eUser, $eDate, $eCatalogServed, 'F2, catalogue de '.$eCatalogServed['structure']['id']);
			$this->checkSwitch($eUser, $eShop, $eDate, $eCatalogServed, TRUE, 'F2, catalogue de '.$eCatalogServed['structure']['id']);
		}

	}

	public function testSellerOutsideRefused(): void {

		[, $eDate, $eCatalog] = $this->createJoined();

		$eStructureOutside = \structure\StructureLib::getById(\structure\FixtureLib::F4);
		$eCatalogOutside = $this->createCatalog($eStructureOutside);

		$eUser = $this->connectSeller(self::EMAIL_OUTSIDE, $eStructureOutside);

		if($this->assertDecorPresent($eStructureOutside->canWriteSelling(), self::EMAIL_OUTSIDE.' vend dans F4') === FALSE) {
			return;
		}

		$this->checkRefused($eUser, $eDate, $eCatalog, 'F4, catalogue de F1');
		$this->checkRefused($eUser, $eDate, $eCatalogOutside, 'F4, son catalogue');

	}

	private function checkServed(\user\User $eUser, Date $eDate, \catalog\Catalog $eCatalog, string $label): void {

		foreach([FALSE, TRUE] as $status) {

			$this->setCatalogs($eDate, $status ? [] : [$eCatalog['id']]);

			$thrown = $this->replayCatalog($eUser, $eDate, $eCatalog, $status);

			$this->assertTrue($thrown instanceof \ViewAction, $label.', '.($status ? 'activer' : 'retirer').' : '.$this->describeThrown($thrown));
			$this->assertEquals($status ? [$eCatalog['id']] : [], DateLib::getById($eDate['id'])['catalogs'], $label.', '.($status ? 'activer' : 'retirer'));

		}

	}

	private function checkRefused(\user\User $eUser, Date $eDate, \catalog\Catalog $eCatalog, string $label): void {

		foreach([FALSE, TRUE] as $status) {

			$catalogs = $status ? [] : [$eCatalog['id']];
			$this->setCatalogs($eDate, $catalogs);

			$thrown = $this->replayCatalog($eUser, $eDate, $eCatalog, $status);

			$this->assertTrue($thrown instanceof \NotAllowedAction, $label.', '.($status ? 'activer' : 'retirer').' : '.$this->describeThrown($thrown));
			$this->assertEquals($catalogs, DateLib::getById($eDate['id'])['catalogs'], $label.', '.($status ? 'activer' : 'retirer').' : la livraison ne change pas');

		}

	}

	/** Le commutateur reste rendu à tous, avec son état : seule l'adresse du geste suit le droit. */
	private function checkSwitch(\user\User $eUser, Shop $eShop, Date $eDate, \catalog\Catalog $eCatalog, bool $expected, string $label): void {

		// Le rejeu a rendu la main à la personne d'avant : l'écran se rend pour celle qui l'ouvre
		\user\ConnectionLib::setOnline($eUser);

		$eStructure = $eUser['email'] === self::EMAIL_HOLDER ? $this->eStructure : $this->eStructureProducer;

		$eShop['cShare'] = ShareLib::getByShop($eShop);

		$h = new DateUi()->getStructures($eStructure, $eShop, $eDate, new \Collection(), RangeLib::getByShop($eShop));

		if(preg_match('/<[^>]+id="catalog-switch-'.$eCatalog['id'].'"[^>]*>/', $h, $match) !== 1) {
			$this->assertFail($label.' : le commutateur du catalogue n\'est pas rendu');
			return;
		}

		$this->assertEquals($expected, str_contains($match[0], '/shop/date:doUpdateCatalog'), $label.' : commutateur');

	}

	private function replayCatalog(\user\User $eUser, Date $eDate, \catalog\Catalog $eCatalog, bool $status): \Throwable {

		return $this->replayPage('shop/date', 'doUpdateCatalog', 'POST', $eUser, [
			'date' => (string)$eDate['id'],
			'catalog' => (string)$eCatalog['id'],
			'status' => $status ? '1' : '0',
		]);

	}

	private function setCatalogs(Date $eDate, array $catalogs): void {

		$eDate['catalogs'] = $catalogs;

		Date::model()
			->select('catalogs')
			->update($eDate);

	}

	/** @return array{0: Shop, 1: Date, 2: \catalog\Catalog, 3: \catalog\Catalog} La boutique, sa livraison, le catalogue de F1, celui de F2 */
	private function createJoined(): array {

		$eShop = $this->createShop('Boutique collective '.uniqid(), ['shared' => TRUE, 'hasPoint' => FALSE]);

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => new \DateTimeImmutable(\Clock::datetime())->modify('-1 day')->format('Y-m-d H:i:s'),
			'orderEndAt' => new \DateTimeImmutable(\Clock::datetime())->modify('+2 days')->format('Y-m-d H:i:s'),
			'deliveryDate' => new \DateTimeImmutable(\Clock::date())->modify('+3 days')->format('Y-m-d'),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog',
		]);

		// Sans build() : il jugerait les dates de commande et de livraison saisies, que le test fixe à des valeurs valides
		DateLib::create($eDate);

		// Les producteurs d'une livraison se lisent avec les catalogues qu'elle sert hors de la gamme : aucun ici
		$eDate['cCatalog'] = new \Collection();

		$catalogs = [];

		foreach([$this->eStructureProducer, $this->eStructure] as $eStructure) {

			$this->joinAsProducer($eShop, $eStructure);

			$eCatalog = $this->createCatalog($eStructure);

			$this->inStructure($eStructure, fn() => RangeLib::create(new Range([
				'shop' => $eShop,
				'structure' => $eStructure,
				'catalog' => $eCatalog,
				'status' => Range::MANUAL,
				'cDate' => new \Collection(),
			])));

			$catalogs[] = $eCatalog;

		}

		return [$eShop, $eDate, ...$catalogs];

	}

	private function createCatalog(\structure\Structure $eStructure): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog([
			'structure' => $eStructure,
			'name' => 'Catalogue '.uniqid(),
			'type' => \catalog\Catalog::PRIVATE,
			'status' => \catalog\Catalog::ACTIVE,
		]);

		// Sans build() : il ne jugerait que le nom saisi
		$this->inStructure($eStructure, fn() => \catalog\CatalogLib::create($eCatalog));

		return $eCatalog;

	}

	private function getUserByEmail(string $email): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

	}

	/** Les adhésions de la personne précédente resteraient en mémoire, et le droit se jugerait sur elles. */
	private function connect(\user\User $eUser): \user\User {

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		return $eUser;

	}

	/** Le rôle s'ouvre sur une copie, en mémoire : écrit en base, il entrerait dans le cache des rôles que partage la dev. */
	private function connectSeller(string $email, \structure\Structure $eStructure): \user\User {

		$eUser = $this->connect($this->getUserByEmail($email));

		$eMember = $eStructure->getMember();
		$eMember['role'] = clone $eMember['role'];
		$eMember['role']['selling'] = TRUE;

		return $eUser;

	}

}
?>
