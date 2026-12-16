<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le critère des relances de factures, écrit deux fois par nécessité : en SQL par
 * `InvoiceLib::applyReminder()`, qui sert au filtre de la liste, au compte des cartes et aux lignes de
 * l'accueil, et en PHP par `Invoice::getPendingReminder()`, que la liste, l'action groupée et l'API
 * appellent facture par facture. Le test monte un cas par règle et vérifie, pour chacun et pour chaque
 * file, que les deux écritures rendent la même réponse et que c'est la bonne, deuxième relance éteinte
 * puis permise.
 *
 * Il tient aussi les trois défauts que le lot L60 du chantier dashboard a fermés : un réglage vide
 * laissait relancer une facture dont l'échéance n'était pas venue, le filtre `reminder` levait une
 * erreur SQL sur ce même réglage, et le compte de la carte retenait les factures déjà relancées. Il
 * tient enfin les deux gestes de l'action groupée (lot L66), chacun ne relançant que les factures de sa
 * file et ignorant les autres.
 *
 * Lancement : dev/test package=selling file=InvoiceReminder
 */
class InvoiceReminderTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	/** Structure de référence, F1 du décor, comme `Dashboard`. */
	const STRUCTURE = \structure\FixtureLib::F1;

	/** Figé pour que chaque échéance et chaque relance tombe toujours du même côté d'aujourd'hui. */
	private const NOW = '2026-06-15 10:00:00';

	/** Le délai de deuxième relance que le test permet : une première relance du 5 juin ou d'avant y ouvre droit. */
	private const SECOND_DAYS = 10;

	protected \structure\Structure $eStructure;

	private Customer $eCustomer;

	private Configuration $eConfiguration;

	private ?int $secondDaysInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new InvoiceModel();
	}

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.static::STRUCTURE.' introuvable');
		}

	}

	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

		// `getPendingReminder()` lit la configuration par `ConfigurationLib::getByStructure()`, mémoïsée par
		// structure : c'est donc l'élément mémoïsé que le test règle, et qu'il remet en `tearDown()`.
		$this->eConfiguration = $this->eStructure->conf(Configuration::class);
		$this->secondDaysInitial = $this->eConfiguration['invoiceSecondReminderDays'];

		// `build()` refuserait un nom fabriqué et demanderait un pays de facturation ; le client n'est ici
		// qu'un porteur de factures, aucune de ses valeurs n'entre dans le critère.
		$this->eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'name' => 'Ai relance '.uniqid(),
			'firstName' => 'Ai',
			'lastName' => 'Relance',
			'email' => NULL,
			'invoiceEmail' => NULL,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($this->eCustomer);

	}

	public function tearDown(): void {

		$this->eConfiguration['invoiceSecondReminderDays'] = $this->secondDaysInitial;

		parent::tearDown();

	}

	/**
	 * Une facture du décor, dans l'état exact que le cas éprouve.
	 *
	 * ⚠️ L'écriture ne passe pas par `InvoiceLib::create()`, qui refuse `Invoice::GENERATED` : une facture
	 * émise s'obtient par la validation d'une facture confirmée, avec sa numérotation et son PDF. Ce que
	 * `build()` aurait vérifié, ce sont des bornes de formulaire sur le montant et les dates ; le décor
	 * veut des échéances et des relances passées, qu'un formulaire refuserait.
	 */
	private function createInvoice(float $price, ?string $dueDate, ?string $paymentStatus, ?string $remindedAt = NULL, ?string $secondRemindedAt = NULL): Invoice {

		$eInvoice = new Invoice([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'number' => 'AI-'.uniqid(),
			'profile' => Invoice::FINAL,
			'taxes' => Invoice::INCLUDING,
			'hasVat' => FALSE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'netPriceIncludingVat' => $price,
			'date' => '2026-05-01',
			'dueDate' => $dueDate,
			'paymentStatus' => $paymentStatus,
			'paymentAmount' => NULL,
			'status' => Invoice::GENERATED,
			'remindedAt' => $remindedAt,
			'secondRemindedAt' => $secondRemindedAt
		]);

		Invoice::model()->insert($eInvoice);

		return $eInvoice;

	}

	/**
	 * Un cas par règle du critère, avec la relance attendue deuxième relance éteinte, puis permise.
	 *
	 * @return array<string, array{0: Invoice, 1: ?string, 2: ?string}>
	 */
	private function seedCases(): array {

		return [
			'échue la veille, jamais relancée' => [$this->createInvoice(100.00, '2026-06-14', Invoice::NOT_PAID), Invoice::REMINDER_FIRST, Invoice::REMINDER_FIRST],
			'échue la veille, sans état de règlement' => [$this->createInvoice(100.00, '2026-06-14', NULL), Invoice::REMINDER_FIRST, Invoice::REMINDER_FIRST],
			'échue aujourd\'hui' => [$this->createInvoice(100.00, '2026-06-15', Invoice::NOT_PAID), NULL, NULL],
			'échéance à venir' => [$this->createInvoice(100.00, '2026-06-30', Invoice::NOT_PAID), NULL, NULL],
			'sans échéance' => [$this->createInvoice(100.00, NULL, Invoice::NOT_PAID), NULL, NULL],
			'réglée' => [$this->createInvoice(100.00, '2026-06-01', Invoice::PAID), NULL, NULL],
			'réglée en partie' => [$this->createInvoice(100.00, '2026-06-01', Invoice::PARTIAL_PAID), NULL, NULL],
			'avoir' => [$this->createInvoice(-100.00, '2026-06-01', Invoice::NOT_PAID), NULL, NULL],
			'relancée dans le délai' => [$this->createInvoice(100.00, '2026-06-01', Invoice::NOT_PAID, '2026-06-06'), NULL, NULL],
			'relancée au bout du délai' => [$this->createInvoice(100.00, '2026-06-01', Invoice::NOT_PAID, '2026-06-05'), NULL, Invoice::REMINDER_SECOND],
			'relancée deux fois' => [$this->createInvoice(100.00, '2026-05-15', Invoice::NOT_PAID, '2026-05-20', '2026-06-01'), NULL, NULL],
		];

	}

	/** Les factures de `$cases` que la requête du critère retient dans la file `$reminder`. */
	private function getSelectedIds(array $cases, string $reminder): array {

		$mInvoice = new InvoiceModel();

		InvoiceLib::applyReminder($mInvoice, $this->eConfiguration, $reminder);

		return $mInvoice
			->select('id')
			->whereStructure($this->eStructure)
			->whereId('IN', array_map(fn(array $case) => $case[0]['id'], $cases))
			->getColumn('id');

	}

	private function assertCriterion(array $cases, int $answer, string $label): void {

		$selected = [];

		foreach([Invoice::REMINDER_FIRST, Invoice::REMINDER_SECOND, Invoice::REMINDER_ANY] as $reminder) {
			$selected[$reminder] = $this->getSelectedIds($cases, $reminder);
		}

		foreach($cases as $name => $case) {

			$eInvoice = $case[0];
			$expected = $case[$answer];

			$this->assertEquals($expected, $eInvoice->getPendingReminder(), $label.', '.$name.' : réponse de getPendingReminder()');
			$this->assertEquals($expected !== NULL, $eInvoice->acceptReminder(), $label.', '.$name.' : réponse de acceptReminder()');

			$this->assertEquals($expected === Invoice::REMINDER_FIRST, in_array($eInvoice['id'], $selected[Invoice::REMINDER_FIRST]), $label.', '.$name.' : file de 1re relance de applyReminder()');
			$this->assertEquals($expected === Invoice::REMINDER_SECOND, in_array($eInvoice['id'], $selected[Invoice::REMINDER_SECOND]), $label.', '.$name.' : file de 2e relance de applyReminder()');
			$this->assertEquals($expected !== NULL, in_array($eInvoice['id'], $selected[Invoice::REMINDER_ANY]), $label.', '.$name.' : les deux files réunies de applyReminder()');

		}

	}

	public function testBothWritingsAgreeWithoutSecondReminder(): void {

		$this->setClock(self::NOW);

		$this->eConfiguration['invoiceSecondReminderDays'] = NULL;

		$this->assertCriterion($this->seedCases(), 1, 'deuxième relance éteinte');

	}

	public function testBothWritingsAgreeWithSecondReminder(): void {

		$this->setClock(self::NOW);

		$this->eConfiguration['invoiceSecondReminderDays'] = self::SECOND_DAYS;

		$this->assertCriterion($this->seedCases(), 2, 'deuxième relance permise');

	}

	/**
	 * Le réglage vide comparait un nombre de jours à `NULL`, ce que PHP 8 fait en booléens : toute facture
	 * impayée dont l'échéance n'était pas aujourd'hui était acceptée, échéance à venir comprise.
	 */
	public function testAnEmptySettingDoesNotAcceptAFutureDueDate(): void {

		$this->setClock(self::NOW);

		$this->eConfiguration['invoiceSecondReminderDays'] = NULL;

		$eInvoice = $this->createInvoice(100.00, '2026-06-30', Invoice::NOT_PAID);

		$this->assertFalse($eInvoice->acceptReminder(), 'une facture dont l\'échéance est à venir ne se relance pas');

	}

	/**
	 * Chaque filtre de la liste rend autant de factures que sa carte en compte, et `?reminder` sans
	 * valeur, l'adresse d'avant les deux files, rend leur réunion.
	 *
	 * Le filtre concaténait le délai dans son SQL, et un délai vide y laissait `INTERVAL  DAY` : le réglage
	 * vide est donc éprouvé aussi.
	 */
	public function testEachListFilterAnswersItsCard(): void {

		$this->setClock(self::NOW);

		foreach([NULL, self::SECOND_DAYS] as $days) {

			$this->eConfiguration['invoiceSecondReminderDays'] = $days;

			$cases = $this->seedCases();
			$nInvoiceReminder = InvoiceLib::countReminder($this->eStructure);

			foreach([
				Invoice::REMINDER_FIRST => $nInvoiceReminder[Invoice::REMINDER_FIRST],
				Invoice::REMINDER_SECOND => $nInvoiceReminder[Invoice::REMINDER_SECOND],
				Invoice::REMINDER_ANY => $nInvoiceReminder[Invoice::REMINDER_FIRST] + $nInvoiceReminder[Invoice::REMINDER_SECOND]
			] as $reminder => $expected) {

				// `getByStructure()` passe `ids` à `explode()` sans attendre sa garde `if:`, d'où la chaîne vide
				// que la page y poserait aussi.
				[, $nInvoice] = InvoiceLib::getByStructure($this->eStructure, search: new \Search(['reminder' => $reminder, 'ids' => '']));

				$this->assertEquals($expected, $nInvoice, 'délai '.($days ?? 'vide').', file '.$reminder.' : la liste filtrée rend autant de factures que la carte en compte');

			}

			$this->assertEquals(2, count($this->getSelectedIds($cases, Invoice::REMINDER_FIRST)), 'délai '.($days ?? 'vide').' : les deux factures du décor en 1re relance sont les deux échues jamais relancées');
			$this->assertEquals(($days === NULL) ? 0 : 1, count($this->getSelectedIds($cases, Invoice::REMINDER_SECOND)), 'délai '.($days ?? 'vide').' : la file de 2e relance n\'a que la facture relancée au bout du délai, et rien sans délai');

		}

	}

	/**
	 * Le compte des cartes retenait une facture déjà relancée, que l'action groupée refusait ensuite, et il
	 * la range désormais dans sa file.
	 */
	public function testTheCountSortsEachInvoiceInItsFile(): void {

		$this->setClock(self::NOW);

		$this->eConfiguration['invoiceSecondReminderDays'] = NULL;

		$before = InvoiceLib::countReminder($this->eStructure);

		$this->createInvoice(100.00, '2026-06-01', Invoice::NOT_PAID, '2026-06-02');

		$this->assertEquals($before, InvoiceLib::countReminder($this->eStructure), 'une facture relancée sans deuxième relance permise ne compte dans aucune file');

		$this->createInvoice(100.00, '2026-06-01', Invoice::NOT_PAID);

		$after = InvoiceLib::countReminder($this->eStructure);

		$this->assertEquals($before[Invoice::REMINDER_FIRST] + 1, $after[Invoice::REMINDER_FIRST], 'une facture jamais relancée compte pour une 1re relance');
		$this->assertEquals($before[Invoice::REMINDER_SECOND], $after[Invoice::REMINDER_SECOND], 'et pas pour une 2e');

		$this->eConfiguration['invoiceSecondReminderDays'] = self::SECOND_DAYS;

		$beforeSecond = InvoiceLib::countReminder($this->eStructure);

		$this->createInvoice(100.00, '2026-06-01', Invoice::NOT_PAID, '2026-06-02');

		$afterSecond = InvoiceLib::countReminder($this->eStructure);

		$this->assertEquals($beforeSecond[Invoice::REMINDER_SECOND] + 1, $afterSecond[Invoice::REMINDER_SECOND], 'relancée treize jours plus tôt, elle compte pour une 2e relance au délai de dix jours');
		$this->assertEquals($beforeSecond[Invoice::REMINDER_FIRST], $afterSecond[Invoice::REMINDER_FIRST], 'et pas pour une 1re');

	}

	/**
	 * Une sélection mêlée, celle des onze cas : chaque geste ne retient que les factures de sa file, et
	 * ignore les autres sans erreur. Le client du décor n'a pas d'adresse, donc chaque facture retenue
	 * s'arrête à `noCustomerEmail`, après le tri et avant tout envoi, ce qui montre lesquelles le geste a
	 * tenté de relancer.
	 */
	public function testEachGestureRemindsOnlyItsFile(): void {

		$this->setClock(self::NOW);

		$this->eConfiguration['invoiceSecondReminderDays'] = self::SECOND_DAYS;

		$cases = $this->seedCases();

		$cInvoice = new \Collection(array_map(fn(array $case) => $case[0], $cases));

		foreach([Invoice::REMINDER_FIRST, Invoice::REMINDER_SECOND] as $reminder) {

			$expected = array_values(array_map(fn(array $case) => $case[0]['id'], array_filter($cases, fn(array $case) => $case[2] === $reminder)));

			$fw = new \FailWatch();

			$cInvoiceReminder = InvoiceLib::reminderCollection($this->eStructure, $cInvoice, $reminder);

			$this->assertEquals($expected, array_values($cInvoiceReminder->getIds()), 'file '.$reminder.' : seules les factures qui attendent cette relance sont retenues');
			$this->assertTrue($fw->has('Invoice::noReminderFirst') === FALSE and $fw->has('Invoice::noReminderSecond') === FALSE, 'file '.$reminder.' : les autres sont ignorées sans erreur');
			$this->assertEquals(count($expected), $fw->count(), 'file '.$reminder.' : chaque facture retenue a été tentée, et elle seule');

		}

	}

	/**
	 * Un geste dont la file ne retient aucune facture de la sélection échoue, et dit laquelle : une
	 * sélection de factures en attente de 1re relance ne part pas par le geste de la 2e, et la 2e ne part
	 * jamais sans délai réglé, même sur une facture relancée il y a longtemps.
	 */
	public function testAGestureWithoutAnyInvoiceOfItsFileFails(): void {

		$this->setClock(self::NOW);

		$this->eConfiguration['invoiceSecondReminderDays'] = NULL;

		$cInvoice = new \Collection([
			$this->createInvoice(100.00, '2026-06-30', Invoice::NOT_PAID),
			$this->createInvoice(100.00, '2026-06-01', Invoice::PAID),
			$this->createInvoice(100.00, '2026-06-01', Invoice::NOT_PAID),
			$this->createInvoice(100.00, '2026-05-01', Invoice::NOT_PAID, '2026-05-02')
		]);

		$fw = new \FailWatch();

		$cInvoiceReminder = InvoiceLib::reminderCollection($this->eStructure, $cInvoice, Invoice::REMINDER_SECOND);

		$this->assertTrue($cInvoiceReminder->empty(), 'rien n\'est retenu pour une 2e relance');
		$this->assertTrue($fw->has('Invoice::noReminderSecond'), 'et le geste le dit');

		$cInvoice = new \Collection([
			$this->createInvoice(100.00, '2026-06-30', Invoice::NOT_PAID),
			$this->createInvoice(100.00, '2026-05-01', Invoice::NOT_PAID, '2026-05-02')
		]);

		$fw = new \FailWatch();

		$cInvoiceReminder = InvoiceLib::reminderCollection($this->eStructure, $cInvoice, Invoice::REMINDER_FIRST);

		$this->assertTrue($cInvoiceReminder->empty(), 'une facture déjà relancée ne repart pas par le geste de la 1re');
		$this->assertTrue($fw->has('Invoice::noReminderFirst'), 'et le geste le dit');

	}

	/**
	 * La relance de toute une file depuis sa tuile (`InvoiceLib::getForReminder()`, route doReminderFirstAll et
	 * doReminderSecondAll) : le serveur retrouve chaque facture qui attend cette relance, au-delà des cent qu'une page
	 * de la liste montre, aucune autre de la structure, et rien d'une autre structure.
	 */
	public function testTheWholeFileIsFoundAcrossPagesAndOnlyInItsStructure(): void {

		$this->setClock(self::NOW);

		$this->eConfiguration['invoiceSecondReminderDays'] = self::SECOND_DAYS;

		$cases = $this->seedCases();

		// Plus qu'une page de la liste (`getByStructure()`, cent factures par page).
		$extra = [];
		for($i = 0; $i < 105; $i++) {
			$extra[] = $this->createInvoice(10.00, '2026-06-01', Invoice::NOT_PAID)['id'];
		}

		$eStructureOther = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F2)
			->get();

		$eCustomerOther = new Customer([
			'structure' => $eStructureOther,
			'type' => Customer::PRIVATE,
			'name' => 'Ai relance ailleurs '.uniqid(),
			'firstName' => 'Ai',
			'lastName' => 'Ailleurs',
			'email' => NULL,
			'invoiceEmail' => NULL,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($eCustomerOther);

		$eInvoiceOther = new Invoice([
			'structure' => $eStructureOther,
			'customer' => $eCustomerOther,
			'number' => 'AI-'.uniqid(),
			'profile' => Invoice::FINAL,
			'taxes' => Invoice::INCLUDING,
			'hasVat' => FALSE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => 100.00,
			'priceIncludingVat' => 100.00,
			'netPriceIncludingVat' => 100.00,
			'date' => '2026-05-01',
			'dueDate' => '2026-06-01',
			'paymentStatus' => Invoice::NOT_PAID,
			'paymentAmount' => NULL,
			'status' => Invoice::GENERATED,
			'remindedAt' => NULL,
			'secondRemindedAt' => NULL
		]);

		Invoice::model()->insert($eInvoiceOther);

		$seeded = array_map(fn(array $case) => $case[0]['id'], $cases);

		foreach([Invoice::REMINDER_FIRST, Invoice::REMINDER_SECOND] as $reminder) {

			$cInvoice = InvoiceLib::getForReminder($this->eStructure, $reminder);
			$ids = $cInvoice->getIds();

			$expected = array_values(array_map(fn(array $case) => $case[0]['id'], array_filter($cases, fn(array $case) => $case[2] === $reminder)));
			if($reminder === Invoice::REMINDER_FIRST) {
				$expected = array_merge($expected, $extra);
			}

			$this->assertEquals([], array_values(array_diff($expected, $ids)), 'file '.$reminder.' : toutes les factures qui attendent cette relance sont retrouvées, toutes pages comprises');
			$this->assertEquals([], array_values(array_diff(array_intersect($ids, $seeded), $expected)), 'file '.$reminder.' : aucune facture du décor qui ne l\'attend pas');
			$this->assertFalse(in_array($eInvoiceOther['id'], $ids), 'file '.$reminder.' : rien d\'une autre structure');
			$this->assertEquals([], $cInvoice->find(fn(Invoice $eInvoice) => $eInvoice['structure']['id'] !== $this->eStructure['id'] or $eInvoice->getPendingReminder() !== $reminder)->getIds(), 'file '.$reminder.' : chaque facture retrouvée est de la structure et attend cette relance');

		}

	}


}
?>
