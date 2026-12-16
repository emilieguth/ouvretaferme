<?php
namespace amap;

/**
 * L'export des adhérents d'une AMAP (`amap/csv:exportCustomers`), par sa route : le fichier est lu
 * dans la `CsvAction` que la page lève, comme le bureau le téléchargerait.
 *
 * Ce qui s'y prouve :
 *
 * 1. l'en-tête suit les fonctionnalités : l'identité seule, plus l'adhésion quand la cotisation est
 *    allumée, plus une colonne par réponse que le formulaire allumé demande ;
 * 2. une ligne porte ce que le produit sait de l'adhérent : la fiche, sa dernière adhésion, les
 *    réponses de sa dernière demande acceptée ;
 * 3. un adhérent retiré ne sort pas, un adhérent inscrit par le bureau sort avec des cellules vides ;
 * 4. les portes : une structure productrice n'a pas cet export, qui n'administre pas l'AMAP non plus ;
 * 5. l'aller-retour : un export, réimporté tel quel par la page d'import dans une autre AMAP, y crée
 *    les mêmes adhérents, et un fichier aux en-têtes de l'ancien export, en codes anglais, s'importe
 *    toujours ;
 * 6. les libellés de l'export ne font reconnaître le fichier qu'à une AMAP : le même tableur est
 *    refusé à une structure productrice.
 *
 * Isolation : la transaction de `DistributionFixtureTest`, une par méthode. Chaque méthode pose les
 * réglages qu'elle suppose.
 *
 * Lancement : dev/test package=amap file=CustomerExport
 */
class CustomerExportTest extends DistributionFixtureTest {

	const IDENTITY = ['Prénom', 'Nom', 'E-mail', 'Téléphone', 'Compte', 'Accord pour les e-mails'];
	const MEMBERSHIP = ['Adhésion', 'Fin de l\'adhésion', 'Montant de l\'adhésion'];

	/** L'AMAP sans adhérent du décor reçoit l'import (`getAmapOther()`). */
	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	/** La transaction est celle du décor partagé, ouverte et annulée autour de chaque méthode. */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	public function testHeaderFollowsTheFeatures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->setFeatures($eStructure, []);
		$this->assertEquals(self::IDENTITY, $this->export($eStructure)[0], 'sans fonctionnalité, l\'identité seule');

		$this->setFeatures($eStructure, ['membership']);
		$this->assertEquals(array_merge(self::IDENTITY, self::MEMBERSHIP), $this->export($eStructure)[0], 'la cotisation allumée ajoute l\'adhésion');

		$this->setFeatures($eStructure, ['form'], [MembershipRequest::FIELD_CHARTER, MembershipRequest::FIELD_ADDRESS]);
		$this->assertEquals(array_merge(self::IDENTITY, ['Adresse postale', 'Charte acceptée']), $this->export($eStructure)[0], 'le formulaire ajoute les réponses qu\'il demande, dans l\'ordre du formulaire');

		$this->setFeatures($eStructure, [], MembershipRequest::FIELDS);
		$this->assertEquals(self::IDENTITY, $this->export($eStructure)[0], 'le formulaire éteint ne sort aucune réponse, même avec des champs ouverts');

		$this->assertEquals(array_slice(CsvLib::getExportCustomersColumns(FALSE, []), 0, 4), array_values(array_diff(\selling\CsvLib::IMPORT_CUSTOMER_COLUMNS_AMAP, ['invite'])), 'les quatre premières colonnes sont celles de l\'import des adhérents, sans le geste d\'invitation : un export se réimporte');

	}

	public function testALineCarriesWhatTheProductKnows(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->setFeatures($eStructure, ['form', 'membership', 'charter'], MembershipRequest::FIELDS, 25.0);

		$this->executePage('amap/'.$this->amap.'/adherer/:doCreate', [
			'firstName' => 'Camille',
			'lastName' => 'zzTest D6',
			'email' => 'zztest.d6.camille@example.org',
			'phone' => '0639980006',
			'price' => (string)MembershipPriceLib::getByAmap($eStructure)->first()['id'],
			'fields' => [
				'address' => "3 rue des Lilas\n69000 Lyon",
				'household' => '4',
				'charter' => '1'
			]
		]);

		$eMembershipRequest = MembershipRequest::model()
			->select(['id', 'token'])
			->whereAmap($eStructure)
			->whereEmail('zztest.d6.camille@example.org')
			->get();

		if($this->assertDecorPresent($eMembershipRequest->notEmpty(), 'la demande de zztest.d6.camille reçue par le formulaire') === FALSE) {
			return;
		}

		$this->executePage('amap/'.$this->amap.'/adherer/confirmer', ['token' => $eMembershipRequest['token']], 'GET');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'témoin : le bureau accepte la demande');

		$eMembershipRequest = MembershipRequestLib::getById($eMembershipRequest['id']);
		$eMembership = MembershipLib::getById($eMembershipRequest['membership']['id']);

		$eCustomerOffice = $this->createCustomer($eStructure, 'Bastien', 'zztest.d6.bastien@example.org');

		$eCustomerGone = $this->createCustomer($eStructure, 'Gaston', 'zztest.d6.gaston@example.org');
		$eCustomerGone['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomerGone, ['status']);

		$lines = $this->byEmail($this->export($eStructure));

		$this->assertEquals([
			'Camille', 'zzTest D6', 'zztest.d6.camille@example.org', '0639980006', s("non"), '',
			s("Cotisation à régler"), $eMembership['endAt'], 25.0,
			"3 rue des Lilas\n69000 Lyon", 4, s("oui")
		], $lines['zztest.d6.camille@example.org'] ?? NULL, 'la fiche, l\'adhésion et les réponses de la demande acceptée');

		$this->assertEquals([
			'Bastien', 'zzTest D6', 'zztest.d6.bastien@example.org', $eCustomerOffice['phone'], s("non"), '',
			'', '', '',
			NULL, NULL, ''
		], $lines['zztest.d6.bastien@example.org'] ?? NULL, 'un adhérent inscrit par le bureau, sans adhésion ni demande : des cellules vides');

		$this->assertFalse(isset($lines['zztest.d6.gaston@example.org']), 'un adhérent retiré ne sort pas');

		// Ce qui est signé reste dit : la charte éteinte ensuite, la colonne garde l'accord donné.
		$this->setFeatures($eStructure, ['form', 'membership'], MembershipRequest::FIELDS, 25.0);

		$lines = $this->byEmail($this->export($eStructure));

		$this->assertEquals(s("oui"), ($lines['zztest.d6.camille@example.org'] ?? [])[11] ?? NULL, 'charte éteinte, l\'export ne dit plus que Camille a accepté la charte');

	}

	public function testTheDoors(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertEquals(\CsvAction::class, $this->executePage('amap/csv:exportCustomers', ['id' => $this->amap], 'GET')[0], 'témoin : le propriétaire de l\'AMAP télécharge');

		$this->assertEquals([\NotExpectedAction::class, 'isAmap'], $this->executePage('amap/csv:exportCustomers', ['id' => $this->producer], 'GET'), 'une structure productrice garde l\'export des clients et n\'a pas celui-ci');

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));

		$this->assertEquals([\NotAllowedAction::class, 'canPersonalData'], $this->executePage('amap/csv:exportCustomers', ['id' => $this->amap], 'GET'), 'qui n\'administre pas l\'AMAP ne l\'exporte pas');

	}

	public function testAnExportImportsIntoAnotherAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$eStructureOther = $this->getAmapOther();

		$this->setFeatures($eStructure, ['form', 'membership'], MembershipRequest::FIELDS, 25.0);

		$emails = ['zztest.g909.bastien@example.org', 'zztest.g909.zoe@example.org'];

		$this->createCustomer($eStructure, 'Bastien', $emails[0]);
		$this->createCustomer($eStructure, 'Zoé', $emails[1]);

		$export = $this->export($eStructure);

		$expected = [];

		foreach($this->byEmail($export) as $email => $line) {

			if(in_array($email, $emails, TRUE)) {
				$expected[$email] = array_slice($line, 0, 4);
			}

		}

		ksort($expected);

		$this->assertEquals(2, count($expected), 'témoin : les deux adhérents sortent de l\'export');

		$this->importThroughPage($eStructureOther, $this->toCsv($export));

		$cCustomer = \selling\Customer::model()
			->select(['firstName', 'lastName', 'email', 'phone'])
			->whereStructure($eStructureOther)
			->whereEmail('IN', $emails)
			->sort('email')
			->getCollection();

		$imported = [];

		foreach($cCustomer as $eCustomer) {
			$imported[$eCustomer['email']] = [$eCustomer['firstName'], $eCustomer['lastName'], $eCustomer['email'], $eCustomer['phone']];
		}

		$this->assertEquals($expected, $imported, 'l\'export réimporté tel quel dans une autre AMAP y crée les mêmes adhérents');

	}

	public function testAnEnglishFileStillImports(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureOther = $this->getAmapOther();

		$this->importThroughPage($eStructureOther, "private_first_name,private_last_name,email,phone,account,opt_in\nAnselme,zzTest G909,zztest.g909.anselme@example.org,0639980909,no,yes\n");

		$eCustomer = \selling\Customer::model()
			->select(['firstName', 'lastName', 'phone'])
			->whereStructure($eStructureOther)
			->whereEmail('zztest.g909.anselme@example.org')
			->get();

		$this->assertEquals(['Anselme', 'zzTest G909', '0639980909'], $eCustomer->empty() ? NULL : [$eCustomer['firstName'], $eCustomer['lastName'], $eCustomer['phone']], 'un fichier de l\'ancien export, aux en-têtes en codes anglais, s\'importe toujours');

	}

	public function testTheLabelsAreNotAFarmFile(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureFarm = $this->getStructure($this->structureFirst);

		$fw = new \FailWatch();

		$file = tempnam(sys_get_temp_dir(), 'amap-csv-');
		file_put_contents($file, "Prénom,Nom,E-mail\nAnselme,zzTest G909,zztest.g909.anselme@example.org\n");

		\Upload::simulate('csv', file_get_contents($file), 'test.csv');

		try {
			$uploaded = \selling\CsvLib::uploadCustomers($eStructureFarm, new CsvUi()->getImportCustomersAliases());
		} finally {
			unset($_FILES['csv']);
			unlink($file);
			\selling\CsvLib::resetCustomers($eStructureFarm);
		}

		$this->assertFalse($uploaded, 'les libellés de l\'export des adhérents ne font pas reconnaître le fichier d\'une structure productrice');
		$this->assertTrue($fw->has('csvSource'), 'qui le refuse pour son format, comme un fichier sans colonne type');

	}

	/**
	 * L'aide passe à `CsvUi::getExportCustomersDataList()` les trois parties de l'export
	 * (`MainObserverLib::getDataLists()`), une liste chacune. Mises bout à bout, elles doivent nommer
	 * sous « Nom de l'entête » chaque colonne que l'export écrit quand tout est allumé, dans son ordre.
	 * Le balisage de ces listes appartient à `main\CsvUi::getDataList()` et change de forme sans que
	 * l'aide soit fausse : il ne se juge pas ici.
	 */
	public function testTheDocNamesEachHeader(): void {

		$parts = CsvLib::getExportCustomersParts();

		$headers = [];

		foreach([$parts['customers'], $parts['membership'], $parts['form']] as $columns) {
			array_push($headers, ...array_column(CsvUi::getExportCustomersDataList($columns), 1));
		}

		$labels = CsvUi::getExportCustomersLabels();

		$this->assertEquals(
			array_map(fn(string $column) => $labels[$column], CsvLib::getExportCustomersColumns(TRUE, MembershipRequest::FIELDS)),
			$headers,
			'l\'aide nomme sous « Nom de l\'entête » chaque colonne que l\'export écrit, dans son ordre'
		);

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	/** Les réglages posés en entier à chaque fois : aucune méthode n'hérite de l'autre. */
	private function setFeatures(\structure\Structure $eStructure, array $features, array $fields = [], ?float $amount = NULL): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$eConfiguration['features'] = $features;
		$eConfiguration['formFields'] = $fields;
		$eConfiguration['charter'] = '<p>Chaque adhérent assure au moins deux permanences par saison.</p>';

		// Sans `build()` : il jugerait la cotisation contre un produit d'adhésion et les champs contre
		// la liste fermée, et ce fichier veut exactement ces réglages pour peser l'en-tête qu'ils donnent.
		// La charte est écrite d'office : sans elle, la demande ne pose pas la case qu'elle doit exporter.
		ConfigurationLib::update($eConfiguration, ['features', 'formFields', 'charter']);

		$this->setMembershipPrice($eStructure, $amount);

		// ⚠️ `ConfigurationLib::getByStructure()` mémoïse la ligne par id de structure pour tout le
		// processus : sans cette purge, la page lirait les réglages d'avant l'écriture.
		$this->forgetSeed();

	}

	/** Le fichier tel que la route le lève, en-tête en première ligne. */
	private function export(\structure\Structure $eStructure): array {

		$action = $this->executePageAction('amap/csv:exportCustomers', ['id' => $eStructure['id']], 'GET');

		if(($action instanceof \CsvAction) === FALSE) {
			throw new \Exception('amap/csv:exportCustomers a levé '.($action === NULL ? 'aucune action' : get_class($action)));
		}

		return new \ReflectionProperty(\CsvAction::class, 'lines')->getValue($action);

	}

	/**
	 * L'AMAP sans adhérent du décor (`seedAmapBlank()`), semée une fois hors transaction : en créer une ici
	 * émettrait un `CREATE DATABASE`, qu'aucune transaction n'annule. Elle naît sans statut légal, que l'import
	 * exige (`Structure::acceptImportExport()`).
	 */
	private function getAmapOther(): \structure\Structure {

		$eStructure = $this->getStructure($this->amapBlank);

		// Sans `build()` : le statut légal se pose au formulaire avec l'identité qu'il exige, que ce
		// fichier n'éprouve pas ; il ne veut que la porte de l'import ouverte, le temps de la transaction.
		\structure\Structure::model()->update($eStructure, ['isLegal' => TRUE]);

		$this->forgetSeed();

		return $this->getStructure($eStructure['id']);

	}

	/** Le tableur téléversé puis importé par les deux gestes de la page, comme le bureau le ferait. */
	private function importThroughPage(\structure\Structure $eStructure, string $content): void {

		$file = tempnam(sys_get_temp_dir(), 'amap-csv-');
		file_put_contents($file, $content);

		\Upload::simulate('csv', file_get_contents($file), 'test.csv');

		try {

			$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('selling/csv:doImportCustomers', ['id' => $eStructure['id']]), 'témoin : la page reçoit le tableur');

			$data = \selling\CsvLib::getCustomers($eStructure);

			$this->assertTrue($data !== NULL, 'la page reconnaît le tableur');

			if($data === NULL) {
				return;
			}

			$this->assertEquals(0, $data['errorsCount'], 'chaque ligne est importable');
			$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('selling/csv:doCreateCustomers', ['id' => $eStructure['id']]), 'témoin : la page crée les adhérents');

		} finally {
			unset($_FILES['csv']);
			unlink($file);
			\selling\CsvLib::resetCustomers($eStructure);
		}

	}

	/** Le fichier tel qu'un tableur l'enregistre, en-tête compris. */
	private function toCsv(array $export): string {

		$handle = fopen('php://memory', 'r+');

		foreach($export as $line) {
			fputcsv($handle, $line, escape: '');
		}

		rewind($handle);

		return stream_get_contents($handle);

	}

	/** Les lignes indexées par courriel, l'en-tête écarté. */
	private function byEmail(array $export): array {

		$lines = [];

		foreach(array_slice($export, 1) as $line) {
			$lines[$line[2]] = $line;
		}

		return $lines;

	}

	private function createCustomer(\structure\Structure $eStructure, string $firstName, string $email): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => 'zzTest D6',
			'email' => $email,
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client '.$firstName.' refusé : '.json_encode($fw->get())));

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

}
?>
