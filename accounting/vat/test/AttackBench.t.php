<?php
namespace vat;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque des déclarations de TVA (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) :
 * chaque route d'écriture ou de lecture de `vat` qui désigne un élément, contre un élément de F1 joué par
 * l'administrateur de F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Lancement : dev/test package=vat file=AttackBench
 */
class AttackBenchTest extends \account\AccountingTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['accounting/vat/page'];

	const MODULES = [
		Declaration::class,
	];

	const UNCOVERED = [];

	const ELEMENTS = [
		'vat/declaration:doCreateOperations' => 'declarationDeclared',
		'vat/declaration:doUpdateAccountStatus' => 'declarationDeclared',
		'vat/declaration:doUpdateRefundReceived' => 'declarationDeclared',
		'vat/declaration:doReopen' => 'declarationDeclared',
		'vat/declaration:doUpdatePaymentStatus' => 'declarationAccounted',
	];

	/** La période déclarée, que les trois routes de `vat` relisent dans les périodes de l'exercice ouvert (`getInput()`). */
	const INPUTS = [
		'vat/vat:/vat/saveCerfa' => ['from' => 'periodFrom', 'to' => 'periodTo'],
		'vat/vat:/vat/doMarkRectified' => ['from' => 'periodFrom', 'to' => 'periodTo'],
		'vat/vat:/vat/doUpdateDeductionChoice' => ['from' => 'periodFrom', 'to' => 'periodTo', 'vatDeductionChoice' => \invoicing\Invoicing::PAYMENT],
		'vat/vat:/declaration-de-tva/detail' => ['field' => '0600'],
	];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne]. La déclaration et les ventes à
	 * régulariser se désignent par leur période, que toute structure a : l'élément est F1, la structure postée.
	 */
	const POSTS = [
		'vat/vat:/vat/saveCerfa' => [\structure\Structure::class, 'id'],
		'vat/vat:/vat/doMarkRectified' => [\structure\Structure::class, 'id'],
		'vat/vat:/vat/doUpdateDeductionChoice' => [\invoicing\Invoicing::class, 'invoicing'],
	];

	const ATTACK_A_ONLY = [
		'vat/vat:/vat/saveCerfa' => 'la déclaration se désigne par sa période dans la base de la structure postée : en (b), B déclarerait la même période chez F2, ce qu\'il a le droit de faire',
		'vat/vat:/vat/doMarkRectified' => 'les écritures de journal se désignent par leur période dans la base de la structure postée : en (b), B marquerait celles de F2, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [
		'Lecture servie en POST qui ne désigne aucun élément (cases dérivées du formulaire recalculées sans rien écrire) : la déclaration se lit par ses dates dans la base de la structure postée, bornée par la garde du constructeur (canObserveAccounting)' => [
			'vat/vat:/vat/computeCerfa',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [
		'vat/declaration:downloadRefund' => 'acceptDownloadRefund : une demande de remboursement complète, que le banc ne pose pas : le témoin ferait sinon imprimer la demande par le navigateur sans tête (RefundLib::generatePdf(), PdfLib::build()), un service que le banc n\'appelle pas',
	];

	private int $declarations = 0;

	/** La déclaration posée sur l'exercice à périodes de F1, que les deux routes de la période rejouent. */
	private Declaration $eDeclarationInPeriods;

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les routes `->get()` rejouées : la déclaration de la période, son détail par case, et les écritures qu'elle
	 * comptabiliserait.
	 */
	protected static function getGetRoutes(): array {
		return [
			'vat/vat:/declaration-de-tva' => ['declarationInPeriods', 'id'],
			'vat/vat:/declaration-de-tva/detail' => ['declarationInPeriods', 'id'],
			'vat/vat:/etats-financiers/declaration-de-tva/operations' => [Declaration::class, 'id'],
		];
	}

	/**
	 * La déclaration se lit dans la base ouverte, celle de B en (b), où celle de A n'existe pas : la page retombe alors
	 * sur la période en cours de B, ou renvoie à sa synthèse quand B n'a aucune période à déclarer, deux réponses qu'il a
	 * le droit de lire. Seules (a) et (c) éprouvent ces routes, par la garde du constructeur (`canObserveAccounting`).
	 */
	protected function getBoundedInAttackB(): array {
		return [
			'vat/vat:/declaration-de-tva' => 'déclaration lue dans la base de B, où celle de A n\'existe pas : la page montre la période en cours de B, ou renvoie à sa synthèse',
			'vat/vat:/declaration-de-tva/detail' => 'déclaration lue dans la base de B, où celle de A n\'existe pas : la page détaille la période en cours de B, ou renvoie à sa synthèse',
		];
	}

	/** Le jour se fige après la date limite de la déclaration 2026 du banc : une période qui court ne se modifie pas. */
	public function setUp(): void {

		parent::setUp();

		// La transaction de chaque test est annulée : la déclaration du test précédent n'existe plus
		$this->eDeclarationInPeriods = new Declaration();

		$this->setClock('2027-05-10 12:00:00');

		$this->setUpAttackers();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testDeclaration(): void {
		$this->attackModule(Declaration::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	/** La première période de l'exercice que la page ouvre pour le témoin. */
	protected function getInput(string $name, mixed $value): mixed {

		if(in_array($value, ['periodFrom', 'periodTo'], TRUE) === FALSE) {
			return $value;
		}

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail('decor.f1.admin@example.org'));

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		try {
			$period = first(VatLib::getAllPeriodForDeclaration($eStructure, $this->getWitnessFinancialYear($eStructure)));
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

		return ($value === 'periodFrom') ? $period['from'] : $period['to'];

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Declaration::class => $this->createDeclaration([]),
			'declarationDeclared' => $this->createDeclaration([
				'status' => Declaration::DECLARED,
				'declaredAt' => '2027-04-20 10:00:00',
				'refundAt' => '2027-04-20 10:00:00',
			]),
			'declarationInPeriods' => $this->createDeclarationInPeriods(),
			\structure\Structure::class => $this->createStructureWithPeriods(),
			\invoicing\Invoicing::class => $this->createInvoicingInPeriod(),
			'declarationAccounted' => $this->createDeclaration([
				'status' => Declaration::ACCOUNTED,
				'declaredAt' => '2027-04-20 10:00:00',
				'accountedAt' => '2027-04-21 10:00:00',
			]),
		};

	}

	/**
	 * L'exercice que la page ouvre pour le témoin : sans `financialYear` dans l'adresse, celui qu'il a regardé en
	 * dernier, sinon le plus récent (`FinancialYearLib::loadFinancialYear()`). L'utilisateur connecté est le témoin.
	 */
	private function getWitnessFinancialYear(\structure\Structure $eStructure): \financialYear\FinancialYear {
		return \financialYear\FinancialYearLib::loadFinancialYear($eStructure, FALSE);
	}

	private function createStructureWithPeriods(): \structure\Structure {

		$this->setUpVatPeriods();

		return \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	/**
	 * Le détail de la case 0600 d'une CA12A ne s'ouvre que sur un exercice qui a des périodes à déclarer et son régime de
	 * TVA : la déclaration porte l'exercice que le témoin ouvre.
	 */
	private function createDeclarationInPeriods(): Declaration {

		// Les deux routes qui la rejouent la demandent dans la même transaction, où sa période est unique
		if($this->eDeclarationInPeriods->notEmpty()) {
			return $this->eDeclarationInPeriods;
		}

		$eFinancialYear = $this->setUpVatPeriods();

		$this->eDeclarationInPeriods = $this->createDeclaration([
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
			'financialYear' => $eFinancialYear,
		]);

		return $this->eDeclarationInPeriods;

	}

	private function createInvoicingInPeriod(): \invoicing\Invoicing {

		$this->setUpVatPeriods();

		return $this->createInvoicing();

	}

	/**
	 * L'exercice que le témoin ouvre déclare sa TVA chaque mois : sans régime ni fréquence, il n'a aucune période, et
	 * les trois routes de la période refusent le témoin. F1, une EARL au bénéfice agricole, relève du simplifié agricole,
	 * qui ouvre les déclarations mensuelles sur option (BOI-TVA-SECT-80-30-60-20).
	 */
	private function setUpVatPeriods(): \financialYear\FinancialYear {

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail('decor.f1.admin@example.org'));

		try {
			$eFinancialYear = $this->getWitnessFinancialYear(\structure\StructureLib::getById(\structure\FixtureLib::F1));
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

		// Sans le Lib : le régime se confirme à l'ouverture de l'exercice, dont le banc ne rejoue pas le formulaire
		\financialYear\FinancialYear::model()
			->select('vatSystem', 'vatFrequency')
			->update($eFinancialYear, ['vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => \financialYear\FinancialYear::MONTHLY]);

		// Les exercices se mémorisent pour la requête, que le rejeu partage avec le test
		\financialYear\FinancialYearLib::deleteCache(\structure\StructureLib::getById(\structure\FixtureLib::F1));

		return $eFinancialYear;

	}

	/** Une facture reçue de F1, hors de toute déclaration : son choix de déduction reste ouvert. */
	private function createInvoicing(): \invoicing\Invoicing {

		$partnerId = random_int(990000000, 999999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => random_int(990000000, 999999999),
			'direction' => \invoicing\Invoicing::IN,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'BANC-'.$partnerId,
			'type' => 380,
			'date' => '2026-03-15',
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => 100.0,
			'priceIncludingVat' => 120.0,
			'netPriceIncludingVat' => 120.0,
			'hasVat' => TRUE,
			'vat' => 20.0,
			'vatByRate' => [['vatRate' => 20.0, 'amount' => 100.0, 'vat' => 20.0]],
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_RECEIVED,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		// Sans build() : une facture naît de la synchronisation avec la plateforme, qui la recopie telle qu'elle la reçoit
		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	/**
	 * Une CA12A de l'exercice 2026 de F1, au crédit de 1 000 € entièrement demandé en remboursement. Une période n'a
	 * qu'une déclaration (index unique sur `from` et `to`) : chaque élément du banc décale son premier jour.
	 */
	private function createDeclaration(array $values): Declaration {

		$this->declarations++;

		$eDeclaration = new Declaration($values + [
			'from' => sprintf('2026-01-%02d', $this->declarations),
			'to' => '2026-12-31',
			'limit' => '2027-05-04',
			'status' => Declaration::DRAFT,
			'cerfa' => Declaration::CA12A,
			'data' => ['0020' => 1000, 'reimburse-c' => 1000, 'reimburse-d' => 1000],
			'expertMode' => TRUE,
			'accountedWithOperations' => FALSE,
			'declaredAt' => NULL,
			'accountedAt' => NULL,
			'refundAt' => NULL,
			'financialYear' => $this->findFinancialYearByYear('2026'),
			'createdBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
			'updatedBy' => \user\UserLib::getByEmail('decor.f1.admin@example.org'),
		]);

		// Insertion directe : saveCerfa() recalcule les cases depuis les écritures de la période et ne pose ni dépôt ni
		// comptabilisation, que seuls leurs propres gestes écrivent ; build() n'aurait vérifié que le montant demandé
		Declaration::model()->insert($eDeclaration);

		return $eDeclaration;

	}

}
?>
