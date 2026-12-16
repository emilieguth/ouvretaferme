<?php
namespace proof;

/**
 * Le décor commun des tests des justificatifs (`TrashPurge.t.php`, `Search.t.php`) : la structure sans le package
 * des abonnements, donc sans offre à éprouver, les droits posés en mémoire, le dépôt tel que la page le fait et les
 * rattachements. Abstraite, l'exécuteur la saute.
 */
abstract class ProofFixtureTest extends \bank\BankFixtureTest {

	const USER = 910101;

	private static ?array $packagesInitial = NULL;
	private static ?array $observersInitial = NULL;
	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	public function setUp(): void {

		// Lus une fois par processus, et avant tout ce qui peut lever : un cas interrompu avant de les rendre ne
		// laisse pas une liste réduite à la lecture du suivant
		self::$packagesInitial ??= \Package::getList();
		self::$observersInitial ??= \Package::getObservers();

		parent::setUp();

		// La structure tient tout ce que le dépôt offre, comme dans la copie publique, qui n'emporte pas le package des
		// abonnements : le produit ne lui demande alors rien (`StructureSetting::hasSubscriptionPackage()`), et la
		// conservation, la corbeille et les portes d'accès ne dépendent d'aucune offre.
		self::hidePackage('subscription');

		StoredFileTest::record();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	public function tearDown(): void {

		self::restorePackages();

		// Les membres lus par le cas, qui ne valent que pour lui
		\structure\MemberLib::clearCache();

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		// Les fichiers des pages sont sur le disque (R-04e), que l'annulation de la transaction ne défait pas
		StoredFileTest::clear();

		parent::tearDown();

		// L'assujettissement d'un cas (`setStructureHasVat()`) part avec la transaction, mais le mémo des
		// réglages survit au cas : il se relit au suivant
		\structure\ConfigurationLib::forget($this->eStructure);

	}

	protected static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	/**
	 * Le package retiré avec ses observateurs : le produit appellerait encore ceux-ci, dont les classes ne se
	 * chargent plus sans lui.
	 */
	private static function hidePackage(string $package): void {

		self::forgetConsumers();

		$packages = self::$packagesInitial;
		unset($packages[$package]);

		\Package::setList($packages);
		\Package::setObservers(array_map(
			fn(array $packageEvents) => array_map(
				fn(array $events) => array_map(fn(array $observers) => array_values(array_diff($observers, [$package])), $events),
				$packageEvents
			),
			self::$observersInitial
		));

	}

	/** Le package rendu au cas, pour une fixture qui éprouve une offre. */
	protected static function restorePackages(): void {

		self::forgetConsumers();

		\Package::setList(self::$packagesInitial);
		\Package::setObservers(self::$observersInitial);

	}

	// La file mémoïse ses consommateurs à la première lecture, sur les observateurs du moment : une liste lue
	// sans le package garderait ses actions inconnues au cas qui le rend, et l'inverse.
	private static function forgetConsumers(): void {
		new \ReflectionProperty(\queue\QueueLib::class, 'actions')->setValue(NULL, NULL);
	}

	/**
	 * `$fqn` est celui du rôle, `NULL` pour un rôle personnalisé, et `$accountingProof` sa case du dépôt,
	 * que lit `Structure::canDepositProof()`.
	 */
	protected function connectAs(string $accounting, ?string $fqn = NULL, bool $accountingProof = TRUE): void {

		$eUser = new \user\User(['id' => self::USER]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'role' => new \structure\Role([
				'fqn' => $fqn,
				'admin' => FALSE,
				'accounting' => $accounting,
				'accountingProof' => $accountingProof,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
				// Les défauts du schéma, que le menu de la structure lit sur tout membre
				'productionExport' => FALSE,
				'accountingAnalyze' => FALSE,
				'sections' => \structure\Role::ALL,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [self::USER => new \Collection([$this->eStructure['id'] => $eMember])] + ($property->getValue() ?? []));

	}

	/** Un PDF que la base de la structure ne porte pas encore : les octets suffisent à le reconnaître. */
	protected static function getPdf(): string {
		return '%PDF-1.4'."\n".'% justificatif '.bin2hex(random_bytes(16))."\n".'%%EOF';
	}

	/**
	 * Un PDF d'une page dont Ghostscript compte les pages, ce que l'import d'un relevé bancaire demande
	 * (`\bank\ImportLib::countPages()`), écrit sans lancer Ghostscript : la table des renvois se calcule ici. `$lines`
	 * s'écrivent dans sa couche de texte, une page blanche sans elles. `$image`, `[largeur, hauteur]` en pixels,
	 * pose en tête de page une image grise de cette taille, un logo en bandeau par exemple. Un commentaire unique
	 * le distingue de tout fichier déjà importé.
	 */
	protected static function getPdfWithPage(array $lines = [], ?array $image = NULL): string {

		$stream = 'BT /F1 11 Tf 50 780 Td 14 TL';

		foreach($lines as $line) {
			$stream .= ' ('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line).') Tj T*';
		}

		$stream .= ' ET';

		if($image !== NULL) {
			$stream .= ' q 400 50 0 0 50 790 cm /Im1 Do Q';
		}

		$objects = [
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >>'.(($image !== NULL) ? ' /XObject << /Im1 6 0 R >>' : '').' >> /Contents 4 0 R >>',
			'<< /Length '.strlen($stream).' >>'."\n".'stream'."\n".$stream."\n".'endstream',
			'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
		];

		if($image !== NULL) {
			$pixels = str_repeat("\x80", $image[0] * $image[1]);
			$objects[] = '<< /Type /XObject /Subtype /Image /Width '.$image[0].' /Height '.$image[1].' /ColorSpace /DeviceGray /BitsPerComponent 8 /Length '.strlen($pixels).' >>'."\n".'stream'."\n".$pixels."\n".'endstream';
		}

		$pdf = '%PDF-1.4'."\n".'% releve '.bin2hex(random_bytes(16))."\n";
		$offsets = [];

		foreach($objects as $index => $object) {
			$offsets[] = strlen($pdf);
			$pdf .= ($index + 1).' 0 obj'."\n".$object."\n".'endobj'."\n";
		}

		$xref = strlen($pdf);

		$pdf .= 'xref'."\n".'0 '.(count($objects) + 1)."\n".'0000000000 65535 f '."\n";

		foreach($offsets as $offset) {
			$pdf .= sprintf('%010d', $offset).' 00000 n '."\n";
		}

		$pdf .= 'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root 1 0 R >>'."\n".'startxref'."\n".$xref."\n".'%%EOF';

		return $pdf;

	}

	protected static function getImage(string $format, int $compression = 6): string {

		$image = new \Imagick();
		$image->newPseudoImage(120, 80, 'gradient:#4a7c2f-#f2e8cf');
		$image->setImageFormat($format);
		$image->setOption('png:compression-level', (string)$compression);
		$image->setImageProperty('comment', bin2hex(random_bytes(8)));

		$content = $image->getImageBlob();
		$image->clear();

		return $content;

	}

	/** Le dépôt tel que la page le fera : `build()` sur le fichier, puis sur le nom. */
	protected function deposit(?string $content = NULL, string $name = 'ticket.pdf'): array {

		$fw = new \FailWatch();

		$eFile = new File();
		$eFile->build(['content'], ['content' => $content ?? self::getPdf()]);

		$eProof = new Proof();
		$eProof->build(['fileName'], ['fileName' => $name]);

		if($fw->ok()) {

			ProofLib::create($eProof, $eFile);

			$givenBack = $eProof['givenBack'];

			$eProof = ProofLib::getById($eProof['id']);
			$eProof['givenBack'] = $givenBack;
			$eProof['cFile'] = FileLib::getByProof($eProof);

		}

		return [$eProof, $fw];

	}

	protected function depositOk(?string $content = NULL, string $name = 'ticket.pdf'): Proof {

		[$eProof, $fw] = $this->deposit($content, $name);

		if($fw->ko()) {
			throw new \Exception('dépôt refusé : '.json_encode($fw->get()));
		}

		return $eProof;

	}

	protected function createThirdPartyByName(string $name, ?string $siren = NULL, ?string $siret = NULL, ?string $vatNumber = NULL): \thirdParty\ThirdParty {

		$this->assertTrue(\thirdParty\ThirdParty::model()->whereName($name)->exists() === FALSE, 'le tiers « '.$name.' » est inconnu de la structure du décor');

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => $name, 'siren' => $siren, 'siret' => $siret, 'vatNumber' => $vatNumber]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	/**
	 * Un SIREN à clé juste qu'aucun tiers de la structure ne porte, ni dans son SIRET. Tiré au hasard, un
	 * SIREN à clé fausse vaudrait non lu (`Proof::getSiren()`).
	 */
	protected function getSiren(): string {

		do {

			$prefix = (string)random_int(90000000, 99999999);
			$digit = 0;

			while(\taxReturn\TaxReturnLib::checkSirenKey($prefix.$digit) === FALSE) {
				$digit++;
			}

			$siren = $prefix.$digit;

		} while(\thirdParty\ThirdPartyLib::getBySiren($siren)->notEmpty());

		return $siren;

	}

	/** Le même SIREN à clé fausse : la clé de Luhn n'admet qu'un dernier chiffre. */
	protected function getSirenWrong(string $siren): string {

		return substr($siren, 0, 8).((int)substr($siren, 8) + 1) % 10;

	}

	/** Le justificatif comme la page le charge : `applyElement` lui pose ses rattachements, `isVatRequired` et `documented`. */
	protected function reload(Proof $eProof): Proof {

		$eProof = ProofLib::getById($eProof['id']);

		if($eProof->empty()) {
			return $eProof;
		}

		ProofLib::fillLinks(new \Collection([$eProof]));
		ProofLib::fillVatRequired(new \Collection([$eProof]));
		ProofLib::fillDocumented(new \Collection([$eProof]));

		return $eProof;

	}

	/** Le jour où la fin de conservation du justificatif a `ProofSetting::ERASE_DELAY_MONTHS` mois, le premier où `eraseExpired()` l'efface. */
	protected function setClockAfterExpiry(Proof $eProof): void {

		$expiresAt = Proof::model()
			->select('expiresAt')
			->whereId($eProof)
			->getValue('expiresAt');

		$this->setClock(date('Y-m-d', strtotime($expiresAt.' +'.ProofSetting::ERASE_DELAY_MONTHS.' months')).' 10:00:00');

	}

	/** La marque posée comme la page la pose : `build()` sur `proofStatus`. */
	protected function markCashflow(\bank\Cashflow $eCashflow, ?string $proofStatus): \FailWatch {

		$fw = new \FailWatch();

		$eCashflow = \bank\CashflowLib::getById($eCashflow['id']);
		$eCashflow->build(['proofStatus'], ['proofStatus' => $proofStatus ?? '']);

		if($fw->ok()) {
			\bank\CashflowLib::update($eCashflow, ['proofStatus']);
		}

		return $fw;

	}

	/** La marque « justificatif manquant » posée comme la page la pose, motif compris. */
	protected function markMissing(\bank\Cashflow|\cash\Cash $e, string $proofReason): \FailWatch {

		$fw = new \FailWatch();

		$e = ($e instanceof \bank\Cashflow) ? \bank\CashflowLib::getById($e['id']) : \cash\CashLib::getById($e['id']);
		$e->build(['proofStatus', 'proofReason'], ['proofStatus' => $e::MISSING, 'proofReason' => $proofReason]);

		if($fw->ok() and $e instanceof \bank\Cashflow) {
			\bank\CashflowLib::update($e, ['proofStatus']);
		} else if($fw->ok()) {
			\cash\CashLib::update($e, ['proofStatus']);
		}

		return $fw;

	}

	protected function markCash(\cash\Cash $eCash, ?string $proofStatus): \FailWatch {

		$fw = new \FailWatch();

		$eCash = \cash\CashLib::getById($eCash['id']);
		$eCash->build(['proofStatus'], ['proofStatus' => $proofStatus ?? '']);

		if($fw->ok()) {
			\cash\CashLib::update($eCash, ['proofStatus']);
		}

		return $fw;

	}

	protected function attachCashflow(Proof $eProof, \bank\Cashflow $eCashflow): \FailWatch {

		$fw = new \FailWatch();

		$eProofCashflow = new Cashflow();
		$eProofCashflow->build(['proof', 'cashflow'], ['proof' => $eProof['id'], 'cashflow' => $eCashflow['id']]);

		if($fw->ok()) {
			CashflowLib::create($eProofCashflow);
		}

		return $fw;

	}

	protected function attachOperation(Proof $eProof, string $hash): \FailWatch {

		$fw = new \FailWatch();

		$eProofOperation = new Operation();
		$eProofOperation->build(['proof', 'hash'], ['proof' => $eProof['id'], 'hash' => $hash]);

		if($fw->ok()) {
			OperationLib::create($eProofOperation);
		}

		return $fw;

	}

	protected function attachCash(Proof $eProof, \cash\Cash $eCash): \FailWatch {

		$fw = new \FailWatch();

		$eProofCash = new Cash();
		$eProofCash->build(['proof', 'cash'], ['proof' => $eProof['id'], 'cash' => $eCash['id']]);

		if($fw->ok()) {
			CashLib::create($eProofCash);
		}

		return $fw;

	}

	protected function createAsset(string $description = 'Collecte véhicule', bool $isGrant = FALSE): \asset\Asset {

		$startDate = $this->getFinancialYear()['startDate'];

		$eAsset = new \asset\Asset([
			'accountNumber' => '2182',
			'accountLabel' => '21820000',
			'value' => 12000.0,
			'residualValue' => 0.0,
			'description' => $description,
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => $isGrant,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $startDate,
			'startDate' => $startDate,
			'endDate' => date('Y-m-d', strtotime($startDate.' + 60 month - 1 day')),
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\asset\Asset::model()->insert($eAsset); // Sans AssetLib : sa création écrit le plan et les écritures d'acquisition, que ce cas n'éprouve pas.

		return $eAsset;

	}

	protected function attachAsset(Proof $eProof, \asset\Asset $eAsset): void {

		$eProofAsset = new Asset([
			'proof' => $eProof,
			'asset' => $eAsset,
		]);

		AssetLib::create($eProofAsset); // Sans build() : le rattachement que l'écran construira, dont ce cas n'éprouve que l'effet.

	}

	/**
	 * Un groupe d'écritures saisi à la main, débit sur la charge et crédit en banque, seul genre de
	 * groupe qui reçoit un justificatif avec celui repris d'un FEC, que `$letter` pose. Rend son hash.
	 */
	protected function createOperationGroup(float $amount, string $description, string $date = '', array $lines = [], \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(), string $letter = \journal\JournalSetting::HASH_LETTER_WRITE): string {

		$hash = \journal\OperationLib::generateHash($letter);

		if($lines === []) {
			$lines = [[self::ACCOUNT_SALARY, \journal\Operation::DEBIT], [\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT]];
		}

		foreach($lines as [$class, $type]) {

			// Sans OperationLib : createFromValues() valide le compte contre le plan de l'exercice et le
			// formulaire de saisie, qui ne sont pas l'objet de ces cas ; seul compte un groupe d'écritures
			// équilibrées sous un même hash, sans opération bancaire ni ligne de caisse.
			$eOperation = new \journal\Operation([
				'financialYear' => $this->getFinancialYear(),
				'journalCode' => $this->getJournalCode(-$amount),
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'thirdParty' => $eThirdParty,
				'date' => ($date === '') ? $this->getFinancialYear()['startDate'] : $date,
				'description' => $description,
				'amount' => $amount,
				'type' => $type,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		return $hash;

	}

	/**
	 * La tenue de l'exercice du décor, écrite en base pour la durée de la transaction : c'est ce que la
	 * porte de l'engagement et ses requêtes lisent. Sans `build()`, qui refuserait la trésorerie à un réel
	 * normal, ce qu'éprouvent justement les cas qui referment la porte.
	 */
	protected function setAccountingType(string $accountingType): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingType' => $accountingType]);

		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * L'assujettissement du décor, écrit en base pour la durée de la transaction : c'est ce qu'une lecture
	 * relit, sur une structure chargée par la tâche. Sans `build()` : le décor bascule l'assujettissement
	 * sans la date d'effet que le formulaire de configuration exigerait et que les cas n'éprouvent pas.
	 */
	protected function setStructureHasVat(bool $hasVat): void {

		\structure\Configuration::model()->whereStructure($this->eStructure)->update(['hasVat' => $hasVat]);
		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->delete();

		\structure\ConfigurationLib::forget($this->eStructure);

	}

	/** Un achat sans TVA, débit en charge et crédit en banque, qui porte le tiers donné sur sa charge. */
	protected function createPurchaseGroup(float $amount, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): string {

		$hash = $this->createOperationGroup($amount, 'Achat du décor des justificatifs', lines: [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::CREDIT],
		]);

		if($eThirdParty->notEmpty()) {

			// Par le modèle, comme le groupe lui-même : seul compte ici le tiers de la ligne de charge
			\journal\Operation::model()
				->whereHash($hash)
				->update(['thirdParty' => $eThirdParty]);

		}

		return $hash;

	}

	protected function linkCashflow(\bank\Cashflow $eCashflow, string $hash): void {

		$cOperation = \journal\Operation::model()
			->select('id')
			->whereHash($hash)
			->getCollection();

		foreach($cOperation as $eOperation) {

			// Par le modèle : l'allocation par le journal pose ce lien, mais elle déduit elle-même la
			// contrepartie de banque et ne monte pas un groupe dont on choisit chaque ligne.
			$eOperationCashflow = new \journal\OperationCashflow([
				'operation' => $eOperation,
				'cashflow' => $eCashflow,
				'hash' => $hash,
			]);

			\journal\OperationCashflow::model()->insert($eOperationCashflow);

		}

	}

	protected function linkCash(\cash\Cash $eCash, string $hash): void {

		$eCash['accountingHash'] = $hash;

		// Sans build() : le hash n'est pas une saisie, c'est le versement en comptabilité qui le pose ;
		// seul compte ici le lien entre la ligne et le groupe.
		\cash\CashLib::update($eCash, ['accountingHash']);

	}

	/**
	 * Une facture électronique reçue versée en comptabilité sous `$hash`, seul lien qui la relie à son
	 * groupe d'écritures (R-106).
	 */
	protected function createInvoicingReceived(string $hash, float $amount): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::IN,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => \Clock::date(),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => $this->getThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => $amount,
			'priceIncludingVat' => $amount,
			'netPriceIncludingVat' => $amount,
			'paymentAmount' => 0.0,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'vatByRate' => [],
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'accountingHash' => $hash,
			'createdAt' => \Clock::datetime(),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	/** Une ligne de caisse posée sans `build()`, rechargée comme le produit la lit. */
	protected function createCashForProof(\cash\Register $eRegister, string $source, float $amount, string $description = 'Ligne du décor des justificatifs'): \cash\Cash {

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => \cash\CashUi::getFirstDate(),
			'type' => \cash\Cash::DEBIT,
			'source' => $source,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'description' => $description,
		]);

		\cash\CashLib::create($eCash); // Sans build() : il vérifierait le type selon la source et les montants, ici cohérents, et la date, celle d'ouverture du cahier.

		return \cash\CashLib::getById($eCash['id']);

	}

	/**
	 * Les fichiers du justificatif encore sur le disque et encore actifs : un fichier effacé reste dix
	 * jours sur le disque, passé en DELETED, avant que `media\CleanLib::delete()` le retire.
	 */
	protected function countContent(Proof $eProof): int {

		$hashes = File::model()
			->whereProof($eProof)
			->whereHash('!=', NULL)
			->getColumn('hash');

		if($hashes === []) {
			return 0;
		}

		return \media\Media::model()
			->whereType('proof-file')
			->whereHash('IN', $hashes)
			->whereStatus(\media\Media::ACTIVE)
			->count();

	}

	/**
	 * L'état de chaque fichier dans la table des médias, dans l'ordre des pages. Un fichier effacé,
	 * supprimé ou purgé passe en DELETED, ce qui le fait retirer du disque dix jours plus tard.
	 */
	protected function getMediaStatuses(\Collection $cFile): array {

		$cMedia = \media\Media::model()
			->select(['hash', 'status'])
			->whereType('proof-file')
			->whereHash('IN', $cFile->getColumn('hash'))
			->getCollection(index: 'hash');

		return $cFile->makeArray(fn($eFile) => $cMedia->offsetExists($eFile['hash']) ? $cMedia[$eFile['hash']]['status'] : NULL);

	}

	/**
	 * Pour chaque page, si son fichier est sur le disque. Les pages se passent telles qu'elles étaient
	 * avant le geste : un effacement remet leur hash à NULL.
	 */
	protected function getOnDisk(\Collection $cFile): array {
		return $cFile->makeArray(fn($eFile) => is_file(\storage\DriverLib::directory().'/'.new \media\ProofFileUi()->getBasenameByHash($eFile['hash'])));
	}

	protected function getFile(Proof $eProof): File {
		return FileLib::getByProof($eProof)->first();
	}

	protected function getContent(Proof $eProof): ?string {
		return FileLib::getContent($this->getFile($eProof));
	}

	/**
	 * L'auteur du décor plutôt qu'un membre posé en mémoire : les pages exécutées passent par
	 * `StructureLib::load()`, qui lit les vues du membre et note sa visite sur sa ligne.
	 */
	protected function connectAuthor(): void {

		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	/**
	 * La page exécutée pour de vrai, dans la transaction du test. Une page qui annule sa transaction sur un
	 * refus vide la pile entière (`rollBack()`, `framework/core/Module.php`), celle du test comprise : tout ce
	 * que la méthode écrirait ensuite partirait hors transaction et resterait en base. La méthode s'arrête
	 * donc là, en échec ; un refus qui ne referme pas la transaction passe. Un cas qui éprouve ce refus
	 * passe par `runPageRolledBack()`.
	 */
	protected function runPage(string $action, string $method, array $input, string $page = 'journal/operation'): \Action {

		$result = $this->executePage($action, $method, $input, $page);

		// La connexion aussi : une instruction DDL valide la transaction sans toucher à la pile
		if($this->getTransactionModel()->inTransaction() === FALSE or $this->getTransactionModel()->pdo()->inTransaction() === FALSE) {

			$fails = [];

			if($result instanceof \FailAction) {
				// Un refus se lève aussi sur un nom seul (`new \FailAction('company\\Reset::closed')`)
				$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($result);
				$fails = is_string($fail) ? [$fail] : array_column($fail->get(), 1);
			}

			throw new \Exception($page.':'.$action.' a annulé la transaction du test ('.json_encode($fails).')');

		}

		return $result;

	}

	/** La page dont le cas attend qu'elle annule la transaction du test : il la rouvre lui-même s'il écrit ensuite. */
	protected function runPageRolledBack(string $action, string $method, array $input, string $page = 'journal/operation'): \Action {
		return $this->executePage($action, $method, $input, $page);
	}

	/** La page exécutée pour de vrai (\Page::execute), avec la requête qu'un navigateur aurait posée. */
	private function executePage(string $action, string $method, array $input, string $page): \Action {

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		// StructureLib::load() lit REQUEST(), une route post() lit POST() et une route de lecture GET()
		$postBefore = $_POST;
		$getBefore = $_GET;
		$requestBefore = $_REQUEST;

		if($method === 'POST') {
			$_POST = $input;
		} else {
			$_GET = $input;
		}

		$_REQUEST = $input + ['structure' => (string)$this->eStructure['id']];

		try {
			\Page::execute([[$page, $action, [], NULL]], new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			$_POST = $postBefore;
			$_GET = $getBefore;
			$_REQUEST = $requestBefore;
			$requestMethod->setValue(NULL, $methodBefore);
		}

		throw new \Exception($page.':'.$action.' n\'a levé aucune action');

	}

}
