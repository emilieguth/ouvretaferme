<?php
namespace proof;

/**
 * Un relevé bancaire reçu en justificatif part dans les imports de la banque (`Proof::isBankStatement()`) : une banque
 * que la connexion bancaire n'atteint pas peut envoyer chaque relevé PDF à l'adresse de dépôt des justificatifs, et
 * l'import du relevé crée les opérations bancaires. Le justificatif garde l'import qu'il a fait naître
 * (`Proof.bankImport`), ou ce qui l'a retenu (`Proof.bankImportRefusal`).
 *
 * L'envoi part de la file (`TREAT`), poussée par chaque écriture de la nature (`ProofLib::update()`), lecture comme
 * correction à la main : un refus de l'import n'a pas à se mêler aux messages de la correction. Le choix du compte à
 * la main l'appelle directement (`send()`), et son refus se lit sur la fiche rechargée, comme celui de la file.
 *
 * L'IBAN du relevé ne part chez aucun modèle de langue (décidé le 2026-12-16) : il se cherche ici, dans la couche de
 * texte du PDF lue sur le serveur, se compare aux comptes, et ne s'écrit ni ne s'affiche nulle part.
 */
class BankStatementLib {

	const TREAT = 'proof.bank-statement';

	// Le refus de l'import au dépôt (`\bank\ImportLib::importStatement()`), tel que le justificatif le garde
	const REFUSALS = [
		'Import::pdfRealService' => Proof::REAL_SERVICE,
		'Import::pdfTest' => Proof::TEST,
		'Import::pdfSize' => Proof::SIZE,
		'Import::pdfFormat' => Proof::FORMAT,
		'Import::pdfLocked' => Proof::LOCKED,
		'Import::pdfUnreadable' => Proof::UNREADABLE,
		'Import::pdfPages' => Proof::PAGES,
		'Import::pdfFiles' => Proof::FILES,
		'Import::pdfImported' => Proof::IMPORTED,
	];

	public static function push(Proof $eProof): void {

		\queue\QueueLib::push(\structure\Structure::getConnected()['id'], self::TREAT, $eProof['id']);

	}

	public static function treatByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		// Ouverte avant ses fonctionnalités : la file sert ses tâches dans un seul processus, où la structure de la
		// tâche précédente ne borne pas celle-ci
		\structure\StructureLib::connectDatabase($eStructure);

		if($eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return;
		}

		self::send($eStructure, new Proof(['id' => $eTask['element']]));

	}

	/**
	 * Envoie le relevé dans les imports du compte `$eBankAccount`, choisi à la main, ou à défaut du compte que désigne
	 * le relevé (`getBankAccount()`). Sans compte désigné, rien ne part, et la fiche propose de le choisir. Un relevé déjà parti ne repart pas, et un fichier déjà importé sur le compte se rattache
	 * à son import sans repartir à la lecture.
	 *
	 * L'import ouvre sa propre transaction et y pousse sa lecture : l'appel ne se fait dans aucune transaction de
	 * Proof. Deux envois à la même seconde peuvent donc faire deux imports, que la garde d'empreinte de l'import
	 * refuse.
	 */
	public static function send(\structure\Structure $eStructure, Proof $eProof, \bank\BankAccount $eBankAccount = new \bank\BankAccount()): void {

		$eProof = Proof::model()
			->select(['id', 'status', 'nature', 'fileName', 'files', 'email', 'createdBy', 'erasedAt', 'bankImport', 'bankImportRefusal'])
			->whereId($eProof)
			->get();

		if(
			$eProof->empty() or
			$eProof['status'] !== Proof::ACTIVE or
			$eProof->isBankStatement() === FALSE or
			self::isSent($eProof) or
			$eProof['erasedAt'] !== NULL
		) {
			return;
		}

		$eProof['cFile'] = FileLib::getByProof($eProof);

		$file = tempnam(sys_get_temp_dir(), 'proof-statement-');

		try {

			if(FileLib::write($eProof, $file) === FALSE) {
				self::write($eProof, new \bank\Import(), Proof::UNREADABLE);
				return;
			}

			if($eBankAccount->empty()) {
				$eBankAccount = self::getBankAccount($eStructure, $eProof, (string)file_get_contents($file));
			}

			if($eBankAccount->empty()) {
				self::write($eProof, new \bank\Import(), Proof::ACCOUNT);
				return;
			}

			$eImport = self::getImported($eBankAccount, $file);

			if($eImport->notEmpty()) {
				self::write($eProof, $eImport, NULL);
				return;
			}

			$fw = new \FailWatch();

			$eImport = \bank\ImportLib::importStatement($eStructure, $eBankAccount, $file, $eProof['fileName']);

			if($fw->ok()) {
				\securing\LogLib::createByValues(\securing\LogSetting::EVENT_BANK_ACCOUNT_IMPORT, $eBankAccount);
				self::write($eProof, $eImport, NULL);
				return;
			}

			// Un import passé entre la recherche et le dépôt porte le même fichier : le relevé s'y rattache. Sans import
			// retrouvé, le refus de la banque reste sur le justificatif (`IMPORTED`)
			if($fw->has('Import::pdfImported')) {

				$eImport = self::getImported($eBankAccount, $file);

				if($eImport->notEmpty()) {
					self::write($eProof, $eImport, NULL);
					return;
				}

			}

			self::write($eProof, new \bank\Import(), self::getRefusal($fw));

		} finally {
			unlink($file);
		}

	}

	/**
	 * Le premier fail connu que l'import a levé. Un fail qu'aucun refus ne nomme se lit comme un fichier illisible :
	 * la fiche propose alors l'envoi de nouveau.
	 */
	private static function getRefusal(\FailWatch $fw): string {

		foreach($fw->get() as [, $failName]) {
			if(array_key_exists($failName, self::REFUSALS)) {
				return self::REFUSALS[$failName];
			}
		}

		return Proof::UNREADABLE;

	}

	/**
	 * L'import du même fichier sur le compte, que l'import refuserait de relire (`\bank\ImportLib::importStatement()`,
	 * même empreinte, ni refusé ni en erreur).
	 */
	private static function getImported(\bank\BankAccount $eBankAccount, string $file): \bank\Import {

		return \bank\Import::model()
			->select(['id'])
			->whereAccount($eBankAccount)
			->whereFileHash(sha1_file($file))
			->whereStatus('NOT IN', [\bank\Import::REFUSED, \bank\Import::ERROR])
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * Le compte où le relevé part de lui-même, vide quand il attend le choix du compte sur sa fiche :
	 * - le compte actif dont l'IBAN, ou celui de sa connexion bancaire, s'imprime dans la couche de texte du PDF, s'il est
	 *   le seul à le porter ;
	 * - sans IBAN qui désigne un compte, le seul compte actif de la structure, pour un relevé que dépose un membre qui
	 *   gère la comptabilité (`isDepositedByManager()`) : rien d'autre ne dit que le relevé est celui de ce compte.
	 *
	 * Un PDF sans couche de texte, scanné ou photographié, n'envoie rien de lui-même : son IBAN ne se lirait que par
	 * l'image, et l'import de la banque l'enverrait de nouveau à l'OCR.
	 */
	public static function getBankAccount(\structure\Structure $eStructure, Proof $eProof, string $pdf): \bank\BankAccount {

		$output = \media\GhostscriptLib::getText($pdf, \bank\BankSetting::IMPORT_PDF_TEXT_TIMEOUT, \bank\BankSetting::IMPORT_PDF_TEXT_LENGTH);

		if($output === NULL or $output['code'] !== 0 or $output['cut'] or trim($output['output']) === '') {
			return new \bank\BankAccount();
		}

		$ibans = self::getIbans($output['output']);

		$cBankAccount = \bank\BankAccountLib::getAll('id');

		// Deux comptes actifs peuvent porter le même IBAN, par une connexion bancaire ou une réactivation : aucun ne
		// l'emporte, et le relevé attend le choix du compte sur sa fiche
		$cBankAccountIban = $cBankAccount->find(function(\bank\BankAccount $eBankAccount) use($ibans): bool {

			foreach([$eBankAccount['iban'], $eBankAccount['enableBankingIban']] as $ibanAccount) {

				if($ibanAccount !== NULL and in_array(self::normalizeIban($ibanAccount), $ibans, TRUE)) {
					return TRUE;
				}

			}

			return FALSE;

		});

		if($cBankAccountIban->notEmpty()) {
			return ($cBankAccountIban->count() === 1) ? $cBankAccountIban->first() : new \bank\BankAccount();
		}

		return ($cBankAccount->count() === 1 and self::isDepositedByManager($eStructure, $eProof)) ? $cBankAccount->first() : new \bank\BankAccount();

	}

	/**
	 * Déposé à la main par un membre qui gère la comptabilité : ni reçu par e-mail, ni déposé par une clé d'API, ni par
	 * un membre qui ne fait que déposer.
	 */
	public static function isDepositedByManager(\structure\Structure $eStructure, Proof $eProof): bool {

		$eProof->expects(['email', 'createdBy']);

		return (
			$eProof['email']->empty() and
			$eProof['createdBy']->notEmpty() and
			$eProof->isDepositedByApi() === FALSE and
			\structure\StructureSetting::hasAccountingApp() and
			$eStructure->isRoleBy($eProof['createdBy'], 'accounting', \structure\Role::FULL)
		);

	}

	/**
	 * Les IBAN d'un texte, sans espaces et en capitales, groupés par quatre ou d'un seul tenant
	 * (FR76 2157 0000 0112 3456 7890 100).
	 *
	 * @return string[]
	 */
	public static function getIbans(?string $text): array {

		$ibans = [];

		if($text !== NULL and preg_match_all('/\b[A-Z]{2}[0-9]{2}(?: ?[A-Z0-9]{4}){2,7}(?: ?[A-Z0-9]{1,3})?\b/', mb_strtoupper($text), $matches) > 0) {
			foreach($matches[0] as $match) {
				$ibans[] = self::normalizeIban($match);
			}
		}

		return array_values(array_unique($ibans));

	}

	public static function normalizeIban(string $iban): string {
		return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $iban));
	}

	private static function write(Proof $eProof, \bank\Import $eImport, ?string $refusal): void {

		$eProof['bankImport'] = $eImport;
		$eProof['bankImportRefusal'] = $refusal;

		ProofLib::update($eProof, ['bankImport', 'bankImportRefusal']);

	}

	/**
	 * Le relevé est parti dans un import que la banque n'a ni refusé ni laissé en erreur. Un import refusé après la
	 * lecture, par exemple parce que le relevé est celui d'un autre compte, laisse le relevé repartir vers un autre.
	 */
	public static function isSent(Proof $eProof): bool {

		$eProof->expects(['bankImport']);

		if($eProof['bankImport']->empty()) {
			return FALSE;
		}

		return \bank\Import::model()
			->whereId($eProof['bankImport'])
			->whereStatus('NOT IN', [\bank\Import::REFUSED, \bank\Import::ERROR])
			->exists();

	}

	/**
	 * L'import du relevé et les comptes où l'envoyer, pour la fiche. Un import supprimé dans la banque se lit vide :
	 * le justificatif dit seulement qu'il est parti. Les comptes ne se proposent qu'à qui peut importer un relevé
	 * (`$canImport`, comme la page des imports).
	 */
	public static function fillProof(Proof $eProof, bool $canImport): void {

		$eProof->expects(['nature', 'bankImport']);

		$eProof['eBankImport'] = new \bank\Import();
		$eProof['cBankAccount'] = new \Collection();

		if($eProof->isBankStatement() === FALSE) {
			return;
		}

		if($eProof['bankImport']->notEmpty()) {

			$eProof['eBankImport'] = \bank\Import::model()
				->select(['id', 'filename', 'status', 'refusal', 'startDate', 'endDate', 'createdAt', 'account' => ['description']])
				->whereId($eProof['bankImport'])
				->get();

		}

		if($canImport and self::isSent($eProof) === FALSE) {
			$eProof['cBankAccount'] = \bank\BankAccountLib::getAll('id');
		}

	}

}
?>
