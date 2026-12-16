<?php
namespace selling;

/**
 * `DemoLib::deleteExcludedDocumentPayments()` retire de la démonstration les règlements et les rapprochements
 * d'une vente ou d'une facture que la copie n'a pas prise, y compris quand elle n'en a pris aucune : l'ORM rend
 * un NOT IN vide par (0), qui n'en aurait retiré aucun.
 *
 * Le test ne lit ni n'écrit les bases du poste : il monte la sienne, y rattache le temps d'une méthode les
 * packages que la méthode lit (`selling`, `payment`, `bank`), y crée leurs tables vides, puis la supprime et
 * rend au processus ses rattachements, comme `structure/test/DemoClose.t.php`. La structure de démonstration
 * est tenue pour connectée, sans quoi la méthode ouvrirait la base de démonstration du poste pour les
 * rapprochements.
 *
 * Lancement : dev/test package=selling file=DemoExcludedDocument
 */
class DemoExcludedDocumentTest extends \Test {

	const BASE_PREFIX = 'dev_demo_document_';

	const PACKAGES = ['selling', 'payment', 'bank'];

	const SALE = 501;
	const SALE_EXCLUDED = 502;
	const INVOICE = 601;
	const INVOICE_EXCLUDED = 602;

	const PAYMENT_SALE = 11;
	const PAYMENT_INVOICE = 12;
	const PAYMENT_WALLET = 13;
	const PAYMENT_SALE_EXCLUDED = 14;
	const PAYMENT_INVOICE_EXCLUDED = 15;
	const PAYMENT_INVOICE_FINAL_EXCLUDED = 16;

	const RECONCILIATION_SALE = 21;
	const RECONCILIATION_INVOICE = 22;
	const RECONCILIATION_PAYMENT_SALE = 23;
	const RECONCILIATION_PAYMENT_WALLET = 24;
	const RECONCILIATION_SALE_EXCLUDED = 25;
	const RECONCILIATION_INVOICE_EXCLUDED = 26;
	const RECONCILIATION_PAYMENT_EXCLUDED = 27;

	private string $base = '';
	private array $packages = [];
	private \structure\Structure $eStructureConnected;

	public function setUp(): void {

		// Avant toute connexion : un setUp() qui lève ensuite laisse à tearDown() de quoi tout rendre au processus.
		$this->base = self::BASE_PREFIX.getmypid();
		$this->packages = \Database::getPackages();

		try {
			$this->eStructureConnected = \structure\Structure::getConnected();
		} catch(\Exception) {
			$this->eStructureConnected = new \structure\Structure();
		}

		$pdo = Sale::model()->pdo();

		$pdo->exec('DROP DATABASE IF EXISTS '.$pdo->api->field($this->base));
		$pdo->exec('CREATE DATABASE '.$pdo->api->field($this->base));

		\Database::addBase($this->base, \Database::getServerByBase(Sale::model()->getDatabase()));

		foreach(self::PACKAGES as $package) {
			\Database::setPackage($package, $this->base);
		}

		\ModuleModel::resetDatabases();

		\structure\Structure::setConnected(new \structure\Structure(['id' => \structure\Structure::DEMO]));

		if($this->isIsolated() === FALSE) {
			return;
		}

		foreach(['selling\Sale', 'selling\Invoice', 'payment\Payment', 'bank\Reconciliation'] as $module) {
			new \ModuleAdministration($module)->createTable();
		}

		// Sans build() ni Lib : la recopie de la démonstration pose ces lignes telles quelles, citant des
		// documents absents, et la méthode n'en lit que les références.
		$payments = [
			self::PAYMENT_SALE => ['source' => '"sale"', 'sale' => self::SALE, 'invoice' => 'NULL', 'invoiceFinal' => 'NULL'],
			self::PAYMENT_INVOICE => ['source' => '"invoice"', 'sale' => 'NULL', 'invoice' => self::INVOICE, 'invoiceFinal' => 'NULL'],
			self::PAYMENT_WALLET => ['source' => '"wallet"', 'sale' => 'NULL', 'invoice' => 'NULL', 'invoiceFinal' => 'NULL'],
			self::PAYMENT_SALE_EXCLUDED => ['source' => '"sale"', 'sale' => self::SALE_EXCLUDED, 'invoice' => 'NULL', 'invoiceFinal' => 'NULL'],
			self::PAYMENT_INVOICE_EXCLUDED => ['source' => '"invoice"', 'sale' => 'NULL', 'invoice' => self::INVOICE_EXCLUDED, 'invoiceFinal' => 'NULL'],
			self::PAYMENT_INVOICE_FINAL_EXCLUDED => ['source' => '"invoice"', 'sale' => 'NULL', 'invoice' => 'NULL', 'invoiceFinal' => self::INVOICE_EXCLUDED],
		];

		foreach($payments as $id => $values) {
			$pdo->exec('INSERT INTO '.$this->getTable(\payment\Payment::model()).' (id, source, sale, invoice, invoiceFinal, structure, method, methodName, status, createdAt) VALUES ('.$id.', '.$values['source'].', '.$values['sale'].', '.$values['invoice'].', '.$values['invoiceFinal'].', '.\structure\Structure::DEMO.', 1, "Espèces", "paid", "2026-01-01 00:00:00")');
		}

		$reconciliations = [
			self::RECONCILIATION_SALE => ['source' => '"sale"', 'sale' => self::SALE, 'invoice' => 'NULL', 'payment' => 'NULL'],
			self::RECONCILIATION_INVOICE => ['source' => '"invoice"', 'sale' => 'NULL', 'invoice' => self::INVOICE, 'payment' => 'NULL'],
			self::RECONCILIATION_PAYMENT_SALE => ['source' => '"wallet"', 'sale' => 'NULL', 'invoice' => 'NULL', 'payment' => self::PAYMENT_SALE],
			self::RECONCILIATION_PAYMENT_WALLET => ['source' => '"wallet"', 'sale' => 'NULL', 'invoice' => 'NULL', 'payment' => self::PAYMENT_WALLET],
			self::RECONCILIATION_SALE_EXCLUDED => ['source' => '"sale"', 'sale' => self::SALE_EXCLUDED, 'invoice' => 'NULL', 'payment' => 'NULL'],
			self::RECONCILIATION_INVOICE_EXCLUDED => ['source' => '"invoice"', 'sale' => 'NULL', 'invoice' => self::INVOICE_EXCLUDED, 'payment' => 'NULL'],
			self::RECONCILIATION_PAYMENT_EXCLUDED => ['source' => '"wallet"', 'sale' => 'NULL', 'invoice' => 'NULL', 'payment' => self::PAYMENT_SALE_EXCLUDED],
		];

		foreach($reconciliations as $id => $values) {
			$pdo->exec('INSERT INTO '.$this->getTable(\bank\Reconciliation::model()).' (id, cashflow, source, sale, invoice, payment, amount, paidAt, createdAt) VALUES ('.$id.', 1, '.$values['source'].', '.$values['sale'].', '.$values['invoice'].', '.$values['payment'].', 10, "2026-01-01", "2026-01-01 00:00:00")');
		}

	}

	public function tearDown(): void {

		if($this->eStructureConnected->empty()) {
			\structure\Structure::resetConnected();
		} else {
			\structure\Structure::setConnected($this->eStructureConnected);
		}

		\Database::setPackages($this->packages);
		\ModuleModel::resetDatabases();

		$pdo = Sale::model()->pdo();
		$pdo->exec('DROP DATABASE IF EXISTS '.$pdo->api->field($this->base));

	}

	public function testDocumentsAbsentWithoutAnyCopied(): void {

		if($this->assertDecorPresent($this->isIsolated(), 'les packages '.implode(', ', self::PACKAGES).' rattachés à la base '.$this->base) === FALSE) {
			return;
		}

		DemoLib::deleteExcludedDocumentPayments();

		$this->assertEquals([self::PAYMENT_WALLET], $this->getIds(\payment\Payment::model()), 'un règlement qui cite une vente ou une facture reste dans la démonstration quand la copie n\'en a pris aucune');
		$this->assertEquals([self::RECONCILIATION_PAYMENT_WALLET], $this->getIds(\bank\Reconciliation::model()), 'un rapprochement qui cite une vente, une facture ou un règlement absents reste dans la démonstration quand la copie n\'en a pris aucun');

	}

	/**
	 * Le cas de chaque nuit : la copie a pris des documents, et d'autres, qu'elle a écartés, ont leurs règlements
	 * et leurs rapprochements recopiés.
	 */
	public function testOnlyDocumentsCopiedKeepTheirPayments(): void {

		if($this->assertDecorPresent($this->isIsolated(), 'les packages '.implode(', ', self::PACKAGES).' rattachés à la base '.$this->base) === FALSE) {
			return;
		}

		// Sans build() ni Lib, et par INSERT IGNORE, qui donne aux colonnes non nommées leur valeur implicite :
		// la méthode ne lit de la vente et de la facture copiées que leur identifiant.
		$pdo = Sale::model()->pdo();
		$pdo->exec('INSERT IGNORE INTO '.$this->getTable(Sale::model()).' (id, structure) VALUES ('.self::SALE.', '.\structure\Structure::DEMO.')');
		$pdo->exec('INSERT IGNORE INTO '.$this->getTable(Invoice::model()).' (id, structure) VALUES ('.self::INVOICE.', '.\structure\Structure::DEMO.')');

		if($this->assertDecorPresent($this->getIds(Sale::model()) === [self::SALE] and $this->getIds(Invoice::model()) === [self::INVOICE], 'la vente et la facture copiées dans la base du test') === FALSE) {
			return;
		}

		DemoLib::deleteExcludedDocumentPayments();

		$this->assertEquals([self::PAYMENT_SALE, self::PAYMENT_INVOICE, self::PAYMENT_WALLET], $this->getIds(\payment\Payment::model()), 'seuls les règlements d\'une vente ou d\'une facture copiées, et ceux sans document, restent dans la démonstration');
		$this->assertEquals([self::RECONCILIATION_SALE, self::RECONCILIATION_INVOICE, self::RECONCILIATION_PAYMENT_SALE, self::RECONCILIATION_PAYMENT_WALLET], $this->getIds(\bank\Reconciliation::model()), 'seuls les rapprochements d\'une vente, d\'une facture ou d\'un règlement copiés restent dans la démonstration');

	}

	/**
	 * Toutes les lectures et écritures de la méthode visent la base du test : sans quoi elle supprimerait
	 * les règlements de la base commune du poste et les rapprochements d'une base de structure.
	 */
	private function isIsolated(): bool {

		foreach([new SaleModel(), new InvoiceModel(), new \payment\PaymentModel(), new \bank\ReconciliationModel()] as $m) {
			if($m->getDatabase() !== $this->base) {
				return FALSE;
			}
		}

		return TRUE;

	}

	private function getTable(\ModuleModel $m): string {
		$pdo = $m->pdo();
		return $pdo->api->field($this->base).'.'.$pdo->api->field($m->getTable());
	}

	/**
	 * Les lignes restées dans la base du test, lues par son nom.
	 */
	private function getIds(\ModuleModel $m): array {

		$ids = [];

		foreach($m->pdo()->select('SELECT id FROM '.$this->getTable($m).' ORDER BY id') as $row) {
			$ids[] = (int)$row['id'];
		}

		return $ids;

	}

}
?>
