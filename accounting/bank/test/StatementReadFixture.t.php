<?php
namespace bank;

/**
 * Le décor des tests du relevé bancaire PDF : le dépôt, le PDF écrit par Ghostscript et les lectures au format
 * que garde `Import.raw`. La lecture de l'installation est remplacée par celle du décor, qui ne lit rien.
 *
 * Les relevés du décor tombent dans le mois du jour du test, que couvre l'exercice ouvert de la
 * structure hôte : l'import crée les exercices de livre des recettes sur la période qu'il importe.
 */
abstract class StatementReadFixtureTest extends BankFixtureTest {

	const IBAN = 'FR7630004000031234567890143';
	const IBAN_OTHER = 'FR7610107001011234567890129';

	/** Les relevés déposés par la méthode : le fichier est sur le disque, que l'annulation de la transaction ne défait pas. */
	protected array $hashes = [];

	protected array $filepaths = [];

	/** Le PDF des relevés déposés par la méthode, écrit une fois par Ghostscript. */
	protected ?string $pdf = NULL;

	/** Le dernier fichier déposé par `deposit()`, le PDF du décor suivi d'un commentaire qui le rend unique. */
	protected ?string $pdfDeposited = NULL;

	public function setUp(): void {

		parent::setUp();

		// Une lecture déclarée par le décor, que chaque cas remplace par le `$read` de `treatByTask()` : les
		// dépôts partent ainsi dans la file sans dépendre du package qui déclare celle de l'installation
		self::getReaderProperty()->setValue(NULL, array_fill_keys(ReaderLib::OPERATIONS, fn() => throw new \Exception('The reading of the decor is never called')));

	}

	public function tearDown(): void {

		self::getReaderProperty()->setValue(NULL, NULL);

		parent::tearDown();

		foreach($this->filepaths as $filepath) {
			unlink($filepath);
		}

		$this->filepaths = [];

		foreach($this->hashes as $hash) {
			\media\MediaSetting::$mediaDriver->delete('bank-statement/'.$hash.'.'.\media\MediaUi::getExtension($hash));
		}

		$this->hashes = [];

	}

	protected function deposit(BankAccount $eBankAccount = new BankAccount(), ?string $pdf = NULL): Import {

		$this->pdf ??= self::getPdf();

		// Chaque dépôt est un fichier distinct : un fichier identique déjà importé sur le compte est refusé au
		// dépôt (`Import::pdfImported`). Un commentaire après la fin du PDF n'en change pas la lecture.
		$this->pdfDeposited = ($pdf ?? $this->pdf).'%'.uniqid()."\n";

		$filepath = $this->writePdf($this->pdfDeposited);

		$eImport = ImportLib::importStatement($this->eStructure, $eBankAccount->notEmpty() ? $eBankAccount : $this->getBankAccount(), $filepath, 'releve.pdf');

		if($eImport->notEmpty()) {
			$this->hashes[] = $eImport['hash'];
		}

		return ImportLib::getById($eImport['id']);

	}

	/** Un fichier temporaire, retiré par `tearDown()`. */
	protected function writePdf(string $content): string {

		$filepath = tempnam(sys_get_temp_dir(), 'pdf');
		file_put_contents($filepath, $content);

		$this->filepaths[] = $filepath;

		return $filepath;

	}

	/**
	 * Un PDF écrit par Ghostscript, que `ImportLib::countPages()` sait compter : des pages blanches, comme un
	 * scan sans couche de texte, ou portant `$text` ; `$locked` le chiffre avec un mot de passe d'ouverture.
	 */
	protected static function getPdf(int $pages = 2, bool $locked = FALSE, ?string $text = NULL): string {

		$filepath = tempnam(sys_get_temp_dir(), 'pdf');

		$passwords = '';

		if($locked) {
			$passwords = '-sOwnerPassword=proprietaire -sUserPassword=lecture ';
		}

		shell_exec('gs -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=pdfwrite '.$passwords.'-sOutputFile='.escapeshellarg($filepath).' -c '.escapeshellarg(str_repeat(($text === NULL) ? 'showpage ' : '/Helvetica findfont 12 scalefont setfont 72 720 moveto ('.$text.') show showpage ', $pages)).' 2>/dev/null');

		$content = file_get_contents($filepath);

		unlink($filepath);

		return $content;

	}

	/** Le mois du jour du test, que couvre l'exercice ouvert du décor. */
	protected function getPeriod(): array {

		return [date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date()))];

	}

	protected function getDay(int $day): string {

		return date('Y-m-', strtotime(\Clock::date())).sprintf('%02d', $day);

	}

	protected function getReading(float $opening, float $closing, array $movements): array {

		[$from, $to] = $this->getPeriod();

		return [
			'releve' => TRUE,
			'carte' => FALSE,
			'devise' => 'EUR',
			'comptes' => [],
			'releves' => [[
				'iban' => NULL,
				'debut' => $from,
				'fin' => $to,
				'solde_debut' => $opening,
				'solde_fin' => $closing,
				'total_debits' => NULL,
				'total_credits' => NULL,
				'mouvements' => $movements,
			]],
		];

	}

	protected function movement(string $operation, ?string $value, string $label, ?float $debit, ?float $credit): array {

		return [
			'date_operation' => $operation,
			'date_valeur' => $value,
			'libelle' => $label,
			'debit' => $debit,
			'credit' => $credit,
		];

	}

	protected function getCashflows(Import $eImport): \Collection {

		return Cashflow::model()
			->select(Cashflow::getSelection())
			->whereImport($eImport)
			->sort(['apiOrder' => SORT_ASC])
			->getCollection();

	}

	protected function getReadingCard(): array {
		return ['releve' => FALSE, 'carte' => TRUE, 'devise' => 'EUR', 'comptes' => [], 'releves' => []];
	}

	protected function getReadingAccepted(string $label = 'CB TEXTE'): array {

		return $this->getReading(100.0, 88.0, [
			$this->movement($this->getDay(2), NULL, $label, 12.0, NULL),
		]);

	}

	/** Le solde de fin lu négatif, comme l'OCR l'a lu sur le relevé du signalement : un écart de 100,00 €. */
	protected function getReadingRefused(): array {

		return $this->getReading(100.0, 87.0, [
			$this->movement($this->getDay(2), NULL, 'CB TEXTE', 12.0, NULL),
			$this->movement($this->getDay(3), NULL, 'CB TEXTE', NULL, 99.0),
		]);

	}

	protected static function getReaderProperty(): \ReflectionProperty {
		return new \ReflectionProperty(ReaderLib::class, 'reader');
	}

}
?>
