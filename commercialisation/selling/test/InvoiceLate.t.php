<?php
namespace selling;

/**
 * La règle qui dit qu'une facture attend son règlement, écrite deux fois par nécessité : en SQL par
 * `InvoiceLib::applyAwaitingPayment()`, qui sert aux filtres et aux tuiles de la liste des factures et au
 * bloc des impayés de l'accueil, et en PHP par `Invoice::isAwaitingPayment()`, que la liste et la fiche
 * d'une facture appellent pour dire son retard. Le test monte une facture par état de règlement, sans état,
 * en brouillon, annulée, à zéro et en avoir, et vérifie que les deux écritures rendent la même réponse et
 * que c'est la bonne. Il tient aussi le retard (`Invoice::getLateDays()`), les filtres neufs de la liste
 * (`overdue`, `toSend`, `amount`, `amountMin`, `amountMax`) et la lecture de la recherche
 * (`InvoiceUi::readOmniboxQuery()`), qui écarte ce qui ne se lit pas.
 *
 * Lancement : dev/test package=selling file=InvoiceLate
 */
class InvoiceLateTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	/** Figé pour que chaque échéance tombe toujours du même côté d'aujourd'hui. */
	private const NOW = '2026-06-15 10:00:00';

	protected \structure\Structure $eStructure;

	private Customer $eCustomer;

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

		// Un client à lui, pour que chaque recherche ne retienne que les factures du test.
		$this->eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'name' => 'Ai retard '.uniqid(),
			'firstName' => 'Ai',
			'lastName' => 'Retard',
			'email' => NULL,
			'invoiceEmail' => NULL,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($this->eCustomer);

	}

	/**
	 * Une facture dans l'état exact que le cas éprouve, écrite sans `InvoiceLib::create()`, qui refuse
	 * `Invoice::GENERATED` (même raison que dans `InvoiceReminder`).
	 */
	private function createInvoice(float $price, ?string $dueDate, ?string $paymentStatus, string $status = Invoice::GENERATED, string $profile = Invoice::FINAL, ?string $emailedAt = NULL, bool $closed = FALSE, ?float $paymentAmount = NULL, string $date = '2026-05-01'): Invoice {

		$eInvoice = new Invoice([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'number' => 'AI-'.uniqid(),
			'profile' => $profile,
			'taxes' => Invoice::INCLUDING,
			'hasVat' => FALSE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'netPriceIncludingVat' => $price,
			'date' => $date,
			'dueDate' => $dueDate,
			'paymentStatus' => $paymentStatus,
			'paymentAmount' => $paymentAmount,
			'status' => $status,
			'emailedAt' => $emailedAt,
			'closed' => $closed,
			'invoicing' => new \invoicing\Invoicing(),
			'remindedAt' => NULL,
			'secondRemindedAt' => NULL
		]);

		Invoice::model()->insert($eInvoice);

		return $eInvoice;

	}

	/**
	 * Un cas par état, avec la réponse attendue de la règle.
	 *
	 * @return array<string, array{0: Invoice, 1: bool}>
	 */
	private function seedCases(): array {

		$cases = [
			'sans état de règlement' => [$this->createInvoice(100.00, '2026-06-01', NULL), TRUE],
			'brouillon' => [$this->createInvoice(100.00, '2026-06-01', NULL, Invoice::DRAFT), FALSE],
			'confirmée' => [$this->createInvoice(100.00, '2026-06-01', NULL, Invoice::CONFIRMED), FALSE],
			'annulée' => [$this->createInvoice(100.00, '2026-06-01', Invoice::NOT_PAID, Invoice::CANCELED), FALSE],
			'à zéro' => [$this->createInvoice(0.00, '2026-06-01', Invoice::NOT_PAID), FALSE],
			'avoir' => [$this->createInvoice(-100.00, '2026-06-01', Invoice::NOT_PAID), FALSE],
		];

		$expected = [
			Invoice::NOT_PAID => TRUE,
			Invoice::PARTIAL_PAID => TRUE,
			Invoice::FAILED => TRUE,
			Invoice::PAID => FALSE,
			Invoice::OVERPAID => FALSE,
			Invoice::NEVER_PAID => FALSE,
		];

		// Chaque valeur de l'énumération a son cas : une valeur ajoutée sans réponse fait échouer le test.
		foreach(Invoice::model()->getPropertyEnum('paymentStatus') as $paymentStatus) {

			if(array_key_exists($paymentStatus, $expected) === FALSE) {
				throw new \Exception('État de règlement '.$paymentStatus.' sans réponse attendue');
			}

			$cases['réglement '.$paymentStatus] = [$this->createInvoice(100.00, '2026-06-01', $paymentStatus), $expected[$paymentStatus]];

		}

		return $cases;

	}

	private function getIds(array $invoices): array {
		return array_map(fn(Invoice $eInvoice) => $eInvoice['id'], $invoices);
	}

	/** Les factures du test que la recherche retient. */
	private function search(array $criteria): array {

		[$cInvoice] = InvoiceLib::getByStructure($this->eStructure, search: new \Search(['customer' => '#'.$this->eCustomer['id']] + $criteria));

		$ids = $cInvoice->getIds();
		sort($ids);

		return $ids;

	}

	private function sorted(array $ids): array {
		sort($ids);
		return $ids;
	}

	public function testBothWritingsAgree(): void {

		$this->setClock(self::NOW);

		$cases = $this->seedCases();

		$mInvoice = new InvoiceModel();
		InvoiceLib::applyAwaitingPayment($mInvoice);

		$selected = $mInvoice
			->select('id')
			->whereStructure($this->eStructure)
			->whereId('IN', $this->getIds(array_column($cases, 0)))
			->getColumn('id');

		foreach($cases as $name => [$eInvoice, $expected]) {
			$this->assertEquals($expected, $eInvoice->isAwaitingPayment(), $name.' : réponse de isAwaitingPayment()');
			$this->assertEquals($expected, in_array($eInvoice['id'], $selected), $name.' : réponse de applyAwaitingPayment()');
		}

	}

	public function testFigures(): void {

		$this->setClock(self::NOW);

		$before = InvoiceLib::getFigures($this->eStructure);

		$this->createInvoice(100.00, '2026-06-01', Invoice::NOT_PAID);
		$this->createInvoice(40.00, '2026-06-30', NULL);
		$this->createInvoice(-100.00, '2026-06-01', Invoice::NOT_PAID);
		$this->createInvoice(100.00, '2026-06-01', Invoice::PAID);
		$this->createInvoice(100.00, '2026-06-01', Invoice::PARTIAL_PAID, paymentAmount: 30.00);
		$this->createInvoice(50.00, '2026-06-01', Invoice::NOT_PAID, date: '2025-05-01');

		$after = InvoiceLib::getFigures($this->eStructure);

		$this->assertEquals([3, 210.0], [$after['awaiting'] - $before['awaiting'], round($after['due'] - $before['due'], 2)], 'en attente de règlement : les factures dues des 12 derniers mois, la réglée en partie pour son reste, ni l\'avoir ni la réglée');
		$this->assertEquals([2, 150.0], [$after[Invoice::REMINDER_FIRST] - $before[Invoice::REMINDER_FIRST], round($after[Invoice::REMINDER_FIRST.'Due'] - $before[Invoice::REMINDER_FIRST.'Due'], 2)], 'première relance : les factures échues sans règlement, émises depuis plus de 12 mois comprises');
		$this->assertEquals([0, 0.0], [$after[Invoice::REMINDER_SECOND] - $before[Invoice::REMINDER_SECOND], round($after[Invoice::REMINDER_SECOND.'Due'] - $before[Invoice::REMINDER_SECOND.'Due'], 2)], 'deuxième relance : aucune facture relancée');

	}

	public function testLateDays(): void {

		$this->setClock(self::NOW);

		$this->assertEquals(1, $this->createInvoice(100.00, '2026-06-14', Invoice::NOT_PAID)->getLateDays(), 'échue la veille');
		$this->assertEquals(14, $this->createInvoice(100.00, '2026-06-01', Invoice::FAILED)->getLateDays(), 'prélèvement échoué');
		$this->assertEquals(NULL, $this->createInvoice(100.00, '2026-06-15', Invoice::NOT_PAID)->getLateDays(), 'échue aujourd\'hui');
		$this->assertEquals(NULL, $this->createInvoice(100.00, '2026-06-30', Invoice::NOT_PAID)->getLateDays(), 'échéance à venir');
		$this->assertEquals(NULL, $this->createInvoice(100.00, NULL, Invoice::NOT_PAID)->getLateDays(), 'sans échéance');
		$this->assertEquals(NULL, $this->createInvoice(100.00, '2026-06-01', Invoice::PAID)->getLateDays(), 'réglée');
		$this->assertEquals(NULL, $this->createInvoice(100.00, '2026-06-01', Invoice::NOT_PAID, profile: Invoice::DEPOSIT)->getLateDays(), 'acompte');
		$this->assertEquals(NULL, $this->createInvoice(-100.00, '2026-06-01', Invoice::NOT_PAID)->getLateDays(), 'avoir');

	}

	public function testFilters(): void {

		$this->setClock(self::NOW);

		$eInvoiceLate = $this->createInvoice(100.00, '2026-06-01', Invoice::NOT_PAID, emailedAt: '2026-05-01 12:00:00');
		$eInvoiceToday = $this->createInvoice(250.40, '2026-06-15', Invoice::PARTIAL_PAID);
		$eInvoiceNoDue = $this->createInvoice(1056.00, NULL, NULL);
		$eInvoicePaid = $this->createInvoice(1055.20, '2026-06-01', Invoice::PAID, emailedAt: '2026-05-01 12:00:00');
		$eInvoiceClosed = $this->createInvoice(80.00, '2026-06-30', Invoice::NOT_PAID, closed: TRUE);
		$eInvoiceDraft = $this->createInvoice(90.00, '2026-06-01', NULL, Invoice::DRAFT);
		$eInvoiceCredit = $this->createInvoice(-1055.50, NULL, NULL);

		$this->assertEquals($this->sorted([$eInvoiceLate['id']]), $this->search(['overdue' => '1']), 'overdue');
		$this->assertEquals($this->sorted([$eInvoiceLate['id'], $eInvoiceToday['id'], $eInvoiceNoDue['id'], $eInvoiceClosed['id']]), $this->search(['awaiting' => '1']), 'awaiting');
		$this->assertEquals($this->sorted([$eInvoiceToday['id'], $eInvoiceNoDue['id'], $eInvoiceCredit['id']]), $this->search(['toSend' => '1']), 'toSend');
		$this->assertEquals($this->sorted([$eInvoiceNoDue['id'], $eInvoicePaid['id'], $eInvoiceCredit['id']]), $this->search(['amount' => 1056.0]), 'amount à un euro près, avoir compris');
		$this->assertEquals($this->sorted([$eInvoiceToday['id'], $eInvoiceNoDue['id'], $eInvoicePaid['id'], $eInvoiceCredit['id']]), $this->search(['amountMin' => 100.0]), 'amountMin exclusif, avoir compris');
		$this->assertEquals($this->sorted([$eInvoiceClosed['id'], $eInvoiceDraft['id']]), $this->search(['amountMax' => 100.0]), 'amountMax exclusif, sans le gros avoir');

		// toSend est le pendant de acceptSendEmail() : chaque facture répond de même des deux côtés.
		$toSend = $this->search(['toSend' => '1']);

		foreach([$eInvoiceLate, $eInvoiceToday, $eInvoiceNoDue, $eInvoicePaid, $eInvoiceClosed, $eInvoiceDraft, $eInvoiceCredit] as $eInvoice) {
			$this->assertEquals($eInvoice->acceptSendEmail(), in_array($eInvoice['id'], $toSend), 'toSend et acceptSendEmail() sur #'.$eInvoice['id']);
		}

	}

	public function testReadOmniboxQuery(): void {

		$this->assertEquals(
			['awaiting' => '1', 'reminder' => Invoice::REMINDER_ANY, 'customer' => '#12', 'amount' => 1056.5, 'from' => '2026-01-01'],
			\selling\InvoiceUi::readOmniboxQuery(['awaiting' => '', 'reminder' => '', 'customer' => '#12', 'amount' => '1 056,50 €', 'from' => '2026-01-01', 'structure' => '7']),
			'lecture des critères posés'
		);

		$this->assertEquals(
			[],
			\selling\InvoiceUi::readOmniboxQuery(['amount' => 'abc', 'amountMin' => '1e400', 'amountMax' => '0', 'from' => '2026-13-45', 'status' => 'inconnu', 'ids' => '1,x', 'invoice' => '1 OR 1', 'name' => ['a'], 'paymentStatus' => 'nope']),
			'ce qui ne se lit pas est écarté'
		);

		$this->assertEquals(
			['amountMax' => 12.0, 'ids' => '3,4'],
			\selling\InvoiceUi::readOmniboxQuery(['amountMax' => '-12', 'ids' => '3,4']),
			'un montant se cherche sans signe'
		);

		$this->assertEquals(
			['status' => Invoice::DRAFT],
			\selling\InvoiceUi::readOmniboxQuery(['status' => Invoice::DRAFT]),
			'un état proposé se lit'
		);

		$this->assertEquals([], \selling\InvoiceUi::readOmniboxQuery(['status' => Invoice::CONFIRMED]), 'une adresse gardée sur « Confirmé » ne filtre plus');

		$this->assertEquals(
			[],
			\selling\InvoiceUi::readOmniboxQuery(['date' => '2026-13']),
			'un mois qui n\'existe pas est écarté, il se nommait « Facturées en ? »'
		);

		$this->assertEquals([], \selling\InvoiceUi::readOmniboxQuery(['date' => '2026-02-31']), 'un jour qui n\'existe pas est écarté');

		$this->assertEquals(
			['date' => '2026-11'],
			\selling\InvoiceUi::readOmniboxQuery(['date' => '2026-11']),
			'un mois se lit'
		);

		$this->assertEquals(['date' => '2026'], \selling\InvoiceUi::readOmniboxQuery(['date' => '2026']), 'une année se cherche toujours par morceau');

	}

	/**
	 * Une page lue de l'adresse va jusqu'à PHP_INT_MAX (`GET('page', 'int')` d'un nombre démesuré) : la liste reste
	 * vide au-delà de la dernière page, sans TypeError sur un décalage devenu float, et une page négative rend la
	 * première.
	 */
	public function testPageOutOfRange(): void {

		[$cInvoiceFirst, $nInvoice] = InvoiceLib::getByStructure($this->eStructure, page: 0);

		[$cInvoice, $nInvoiceFar] = InvoiceLib::getByStructure($this->eStructure, page: PHP_INT_MAX);

		$this->assertTrue($cInvoice->empty(), 'la page la plus lointaine est vide');
		$this->assertEquals($nInvoice, $nInvoiceFar, 'et compte toujours les factures de la structure');

		[$cInvoiceNegative] = InvoiceLib::getByStructure($this->eStructure, page: -1);

		$this->assertEquals($cInvoiceFirst->getIds(), $cInvoiceNegative->getIds(), 'une page négative rend la première');

	}

	/**
	 * Les suggestions rendent ce que l'ancien formulaire cherchait : un nom partiel qui désigne plusieurs clients les
	 * cherche tous, une date se tape en morceau, et « moins de 0 € » n'est pas proposé, le montant étant sans signe.
	 */
	public function testSuggestions(): void {

		$ui = new \selling\InvoiceUi();
		$values = fn(\Collection $cCustomer, string $query) => array_column($ui->getOmniboxSuggestions($this->eStructure, [], $cCustomer, $query), 'value');

		$cCustomer = new \Collection([
			new \selling\Customer(['id' => 1, 'name' => 'Biocoop Tokoro']),
			new \selling\Customer(['id' => 2, 'name' => 'Biocoop Le Grenier']),
		]);

		$this->assertTrue(in_array('customer:Biocoop', $values($cCustomer, 'Biocoop'), TRUE), 'plusieurs clients, une suggestion qui les réunit');
		$this->assertFalse(in_array('customer:Tokoro', $values(new \Collection([$cCustomer->first()]), 'Tokoro'), TRUE), 'un seul client, pas de suggestion par nom');

		$this->assertTrue(in_array('date:11', $values(new \Collection(), '11'), TRUE), 'une date en morceau');
		$this->assertTrue(in_array('date:2026-11', $values(new \Collection(), '11/2026'), TRUE), 'un mois tapé à la française');
		$this->assertFalse(in_array('date:Bio', $values(new \Collection(), 'Bio'), TRUE), 'un mot n\'est pas une date');

		$this->assertFalse(in_array('amountMax:0', $values(new \Collection(), '0'), TRUE), 'pas de montant sous 0 €');
		$this->assertTrue(in_array('amountMax:12', $values(new \Collection(), '12'), TRUE), 'moins de 12 €');

		$this->assertTrue(in_array('toSend:1', $values(new \Collection(), 'envoyer'), TRUE), 'les factures à envoyer, sans tuile, par la recherche');

		$this->assertFalse(in_array('status:'.Invoice::CONFIRMED, $values(new \Collection(), ''), TRUE), '« Confirmé » n\'est plus proposé');
		$this->assertTrue(in_array('status:'.Invoice::DRAFT, $values(new \Collection(), ''), TRUE), 'les autres états restent proposés');

		// Les mois en pastilles, du mois suivant aux trois mois qui précèdent le courant, puis le sélecteur des autres.
		$this->setClock('2026-11-30 12:00:00');

		$suggestions = $ui->getOmniboxSuggestions($this->eStructure, [], new \Collection(), '');
		$months = array_values(array_filter($suggestions, fn(array $suggestion) => str_starts_with($suggestion['value'], 'date:')));

		$this->assertEquals(['date:2026-12', 'date:2026-11', 'date:2026-10', 'date:2026-09', 'date:2026-08'], array_column($months, 'value'), 'cinq mois sans rien taper, un 30 novembre compris');
		$this->assertEquals('2026', $months[0]['calendar'][1], 'chaque mois porte sa pastille, l\'année dessous');

		$selector = array_values(array_filter($suggestions, fn(array $suggestion) => $suggestion['value'] === 'months'));
		$this->assertTrue(str_contains($selector[0]['months'] ?? '', 'date=2027-02'), 'le sélecteur va jusqu\'à trois mois devant');
		$this->assertTrue(str_contains($selector[0]['months'] ?? '', 'date='.substr($this->eStructure['createdAt'], 0, 4).'-01'), 'et depuis janvier de l\'année de création');
		$this->assertFalse(str_contains($selector[0]['months'] ?? '', 'date=2027-03'), 'pas un mois de plus un 30 novembre');

		$retained = array_values(array_filter($ui->getOmniboxSuggestions($this->eStructure, ['date' => '2026-10'], new \Collection(), ''), fn(array $suggestion) => $suggestion['value'] === 'date:2026-10'));
		$this->assertEquals(TRUE, $retained[0]['selected'] ?? NULL, 'le mois retenu reste dans sa rangée, cerné');

		$this->assertEquals(['date:2026-11'], array_column(array_filter($ui->getOmniboxSuggestions($this->eStructure, [], new \Collection(), 'novembre 2026'), fn(array $suggestion) => str_starts_with($suggestion['value'], 'date:')), 'value'), 'un mois tapé en toutes lettres');

	}

	/**
	 * Une valeur posée reste dans sa rangée, marquée, et mène à la liste sans elle, les autres critères gardés.
	 */
	public function testSuggestionsRetained(): void {

		$ui = new \selling\InvoiceUi();
		$base = \structure\StructureUi::urlSellingInvoices($this->eStructure);

		$filters = ['status' => Invoice::GENERATED, 'paymentStatus' => Invoice::PAID, 'overdue' => '1', 'toSend' => '1'];
		$suggestions = array_column($ui->getOmniboxSuggestions($this->eStructure, $filters, new \Collection(), ''), NULL, 'value');

		foreach($filters as $criterion => $value) {

			$suggestion = $suggestions[$criterion.':'.$value] ?? [];

			$this->assertEquals(TRUE, $suggestion['selected'] ?? NULL, $criterion.' retenu reste dans sa rangée');
			$this->assertEquals($base.'?'.http_build_query(array_diff_key($filters, [$criterion => TRUE])), $suggestion['url'] ?? NULL, $criterion.' retenu mène à la liste sans lui');

		}

		$this->assertFalse(isset($suggestions['status:'.Invoice::DRAFT]['selected']), 'une valeur non posée n\'est pas marquée');
		$this->assertEquals($base.'?'.http_build_query(['status' => Invoice::DRAFT] + $filters), $suggestions['status:'.Invoice::DRAFT]['url'], 'et remplace la valeur posée de son critère');

		// En tête de liste, une valeur tapée retenue serait prise par Entrée et retirerait le critère retapé.
		$typed = array_column($ui->getOmniboxSuggestions($this->eStructure, ['amount' => '50'], new \Collection(), '50'), 'value');
		$this->assertFalse(in_array('amount:50', $typed, TRUE), 'un montant retapé ne se propose pas');
		$this->assertTrue(in_array('amountMin:50', $typed, TRUE), 'ses voisins se proposent');

	}

}
?>
