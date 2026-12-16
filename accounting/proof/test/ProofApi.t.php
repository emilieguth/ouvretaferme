<?php
namespace proof;

/**
 * Les justificatifs par l'API (`accounting/proof/api/Proof_0_1beta.a.php`), par `\ApiRoute::run()` : le
 * dépôt (création, renvoi du même fichier, fichier effacé rendu, pages suivantes, les refus de la route,
 * et le scope `accounting.proof:write` ou `accounting:write`, qui ouvrent les deux dépôts), puis la lecture (liste,
 * fiche, pages et téléchargement, et le scope `accounting.proof:read` ou `accounting:read`, qui les ouvrent, et sans
 * lesquels un dépôt rend son seul identifiant).
 *
 * Lancement : dev/test package=proof file=ProofApi
 */
class ProofApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ProofModel();
	}

	/** Les fichiers des pages sont sur le disque, que l'annulation de la transaction ne défait pas. */
	public function setUp(): void {

		parent::setUp();

		StoredFileTest::record();

	}

	public function tearDown(): void {

		StoredFileTest::clear();

		\api\ApiSetting::$devScopes = NULL;

		parent::tearDown();

	}

	/** Un PDF que la base de la structure ne porte pas encore : les octets suffisent à le reconnaître. */
	private static function getPdf(): string {
		return '%PDF-1.4'."\n".'% justificatif '.bin2hex(random_bytes(16))."\n".'%%EOF';
	}

	private static function getJpeg(): string {

		$image = new \Imagick();
		$image->newPseudoImage(120, 80, 'gradient:#4a7c2f-#f2e8cf');
		$image->setImageFormat('jpeg');
		$image->setImageProperty('comment', bin2hex(random_bytes(8)));

		$content = $image->getImageBlob();
		$image->clear();

		return $content;

	}

	private function deposit(string $content, string $fileName = 'facture.pdf'): array {

		return $this->callApi('POST', 'proof', body: [
			'fileName' => $fileName,
			'content' => base64_encode($content),
		]);

	}

	private function countProofs(): int {
		return Proof::model()->count();
	}

	public function testDepositCreatesAProofSignedByTheApiAccount(): void {

		$before = $this->countProofs();

		$response = $this->deposit(self::getPdf());

		$this->assertEquals(201, $response['status'], 'un fichier neuf crée le justificatif');
		$this->assertEquals($before + 1, $this->countProofs(), 'et une ligne de plus');

		$eProof = ProofLib::getById($response['body']['id'] ?? 0, ['fileName', 'type', 'files', 'payer', 'email', 'createdBy']);

		$this->assertTrue($eProof->notEmpty(), 'la réponse rend son identifiant');
		$this->assertEquals('facture.pdf', $eProof['fileName'], 'il porte le nom envoyé');
		$this->assertEquals(Proof::PDF, $eProof['type'], 'et le type reconnu sur les octets');
		$this->assertEquals(\user\UserSetting::$apiUserId, $eProof['createdBy']['id'], 'il est signé du compte d\'API, d\'où vient son picto');
		$this->assertTrue($eProof['email']->empty(), 'sans e-mail');
		$this->assertEquals(NULL, $eProof['payer'], 'et sans réponse à « Qui a payé »');
		$this->assertEquals('pdf', $response['body']['type'] ?? NULL, 'la fiche rendue dit le type');
		$this->assertFalse(array_key_exists('createdBy', $response['body']), 'pas le déposant');

	}

	public function testTheSameFileReturnsTheExistingProof(): void {

		$content = self::getPdf();

		$first = $this->deposit($content);
		$this->assertEquals(201, $first['status'], 'contrôle : le premier envoi crée');

		$before = $this->countProofs();

		$again = $this->deposit($content, 'autre-nom.pdf');

		$this->assertEquals(200, $again['status'], 'le renvoi du même fichier rend 200');
		$this->assertEquals($first['body']['id'], $again['body']['id'] ?? NULL, 'et le justificatif existant');
		$this->assertEquals('facture.pdf', $again['body']['fileName'] ?? NULL, 'tel qu\'il est, sous son nom d\'origine');
		$this->assertEquals($before, $this->countProofs(), 'sans aucune ligne de plus');

	}

	public function testAnErasedFileIsGivenBack(): void {

		$content = self::getPdf();

		$first = $this->deposit($content);
		$this->assertEquals(201, $first['status'], 'contrôle : le premier envoi crée');

		ProofLib::erase(ProofLib::getById($first['body']['id']));

		$this->assertTrue(FileLib::getByContent($content)['hash'] === NULL, 'contrôle : son fichier est effacé');

		$again = $this->deposit($content);

		$this->assertEquals(200, $again['status'], 'le fichier rendu répond 200');
		$this->assertEquals($first['body']['id'], $again['body']['id'] ?? NULL, 'sur le justificatif qui l\'avait perdu');
		$this->assertTrue(FileLib::getByContent($content)['hash'] !== NULL, 'qui le porte de nouveau');

	}

	public function testRefusals(): void {

		$before = $this->countProofs();

		$invalid = $this->callApi('POST', 'proof', body: ['fileName' => 'facture.pdf', 'content' => 'pas du base64 !']);
		$this->assertEquals(400, $invalid['status'], 'un base64 invalide est refusé');
		$this->assertEquals('File::content.received', $invalid['body'][0]['code'] ?? NULL, 'comme un fichier qui n\'est pas arrivé');

		$unknown = $this->deposit('ni un PDF ni une image');
		$this->assertEquals(400, $unknown['status'], 'un type inconnu est refusé');
		$this->assertEquals('File::content.type', $unknown['body'][0]['code'] ?? NULL, 'par la chaîne du fichier');

		$array = $this->callApi('POST', 'proof', body: ['fileName' => 'facture.pdf', 'content' => ['x']]);
		$this->assertEquals(400, $array['status'], 'un contenu qui n\'est pas une chaîne est refusé, sans erreur du serveur');
		$this->assertEquals('missing_content', $array['body'][0]['code'] ?? NULL, 'comme un contenu absent');

		$name = $this->callApi('POST', 'proof', body: ['fileName' => ['x'], 'content' => base64_encode(self::getPdf())]);
		$this->assertEquals(400, $name['status'], 'un nom qui n\'est pas une chaîne est refusé');
		$this->assertEquals('missing_file_name', $name['body'][0]['code'] ?? NULL, 'comme un nom absent');

		$eFolder = new Folder();
		$eFolder->build(['name'], ['name' => 'Dossier libre']);
		FolderLib::create($eFolder);

		foreach([(string)$eFolder['id'], $eFolder['id']] as $folder) {
			$custom = $this->callApi('POST', 'proof', body: ['fileName' => 'facture.pdf', 'content' => base64_encode(self::getPdf()), 'folder' => $folder]);
			$this->assertEquals(400, $custom['status'], 'un id de dossier libre est refusé, l\'API ne publie que les dossiers fixes');
			$this->assertEquals('Proof::folder.check', $custom['body'][0]['code'] ?? NULL, 'comme une valeur hors de l\'enum');
		}

		$this->assertEquals($before, $this->countProofs(), 'aucun refus n\'écrit');

	}

	/**
	 * Une installation qui ne reçoit aucun fichier (`MainSetting::$uploadOpen`, fermé sur le bac à sable) refuse
	 * le dépôt comme la page suivante, avant de décoder le contenu, et rien n'est écrit.
	 */
	public function testRefusedWhenUploadClosed(): void {

		$photo = $this->deposit(self::getJpeg(), 'ticket.jpg');
		$this->assertEquals(201, $photo['status'], 'témoin : ouvert, la photo crée le justificatif');

		$proofsBefore = $this->countProofs();
		$filesBefore = File::model()->count();

		$uploadOpenInitial = \main\MainSetting::$uploadOpen;
		\main\MainSetting::$uploadOpen = FALSE;

		try {
			$deposit = $this->deposit(self::getPdf());
			$page = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $photo['body']['id']]);
		} finally {
			\main\MainSetting::$uploadOpen = $uploadOpenInitial;
		}

		$this->assertEquals(403, $deposit['status'], 'le dépôt est refusé');
		$this->assertEquals('upload_not_allowed', $deposit['body'][0]['code'] ?? NULL, 'le dépôt, par la garde des fichiers');

		$this->assertEquals(403, $page['status'], 'la page suivante est refusée');
		$this->assertEquals('upload_not_allowed', $page['body'][0]['code'] ?? NULL, 'la page, par la garde des fichiers');

		$this->assertEquals([$proofsBefore, $filesBefore], [$this->countProofs(), File::model()->count()], 'aucun justificatif ni aucune page de plus');

	}

	/** `accounting.proof:write` ouvre les deux dépôts à lui seul, sans rien ouvrir de la comptabilité. */
	public function testProofWriteAloneDeposits(): void {

		\api\ApiSetting::$devScopes = ['accounting.proof:write'];

		$response = $this->deposit(self::getJpeg(), 'ticket.jpg');
		$this->assertEquals(201, $response['status'], 'une clé qui ne porte que accounting.proof:write dépose');

		$page = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $response['body']['id']]);
		$this->assertEquals(201, $page['status'], 'et ajoute une page');

		$read = $this->callApi('GET', 'journalCodeList');
		$this->assertEquals(403, $read['status'], 'sans rien lire de la comptabilité');
		$this->assertEquals('scope_not_allowed', $read['body'][0]['code'] ?? NULL, 'faute de accounting:read');

	}

	/**
	 * `accounting:write` ouvre `accounting.proof:write` (décidé le 2026-11-04) et ouvre les deux dépôts, et la
	 * réponse suit la lecture que la clé porte : la fiche avec `accounting:read`, l'identifiant seul sans.
	 * `accounting:read` seul ne dépose pas.
	 */
	public function testAccountingWriteDeposits(): void {

		\api\ApiSetting::$devScopes = ['accounting:read'];

		$before = $this->countProofs();

		$response = $this->deposit(self::getPdf());
		$this->assertEquals(403, $response['status'], 'accounting:read ne dépose pas');
		$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, 'accounting:read, faute de accounting.proof:write ou accounting:write');
		$this->assertEquals($before, $this->countProofs(), 'accounting:read, sans rien écrire');

		$page = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => 999999999]);
		$this->assertEquals(403, $page['status'], 'accounting:read n\'ajoute pas de page, refusé avant de chercher le justificatif');

		\api\ApiSetting::$devScopes = ['accounting:read', 'accounting:write'];

		$response = $this->deposit(self::getJpeg(), 'ticket.jpg');
		$this->assertEquals(201, $response['status'], 'accounting:write dépose');
		$this->assertTrue(isset($response['body']['reading']), 'avec accounting:read, la réponse rend la fiche');

		$page = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $response['body']['id']]);
		$this->assertEquals(201, $page['status'], 'accounting:write ajoute une page');

		\api\ApiSetting::$devScopes = ['accounting:write'];

		$response = $this->deposit(self::getPdf());
		$this->assertEquals(201, $response['status'], 'accounting:write seul dépose');
		$this->assertEquals(['id' => $response['body']['id']], $response['body'], 'sans accounting:read, la réponse ne rend que l\'identifiant');

	}

	/**
	 * Hors dev, l'écriture de l'API reste fermée (`ApiSetting::IS_API_WRITE_ACTIVE`), ce que le second
	 * argument éprouve ici : `accounting.proof:write` s'ouvre quand même, `accounting:write` non.
	 */
	public function testProofWriteOpensOutsideTheWriteBeta(): void {

		$this->assertFalse(in_array($this->eStructure['id'], \structure\StructureSetting::API_STRUCTURE_BETA, TRUE), 'contrôle du décor : la structure n\'est pas dans la bêta de l\'écriture');

		$this->assertTrue($this->eStructure->acceptApiScope('accounting.proof:write', FALSE), 'accounting.proof:write, écriture fermée');
		$this->assertFalse($this->eStructure->acceptApiScope('accounting:write', FALSE), 'accounting:write reste fermé');
		$this->assertFalse($this->eStructure->acceptApiScope('commercialisation:write', FALSE), 'comme les autres écritures, hors de la production qui a sa porte');

		$this->assertTrue(in_array('accounting.proof:write', $this->eStructure->getApiScopes(), TRUE), 'la page des clés propose le dépôt');

		$this->assertTrue($this->eStructure->acceptApiScope('accounting.proof:read', FALSE), 'accounting.proof:read s\'ouvre avec lui');
		$this->assertTrue(in_array('accounting.proof:read', $this->eStructure->getApiScopes(), TRUE), 'la page des clés propose la lecture');

	}

	/** Un justificatif de deux pages, déposé par la clé de chaque cas, qui porte tous les scopes. */
	private function depositTwoPages(): int {

		$photo = $this->deposit(self::getJpeg(), 'ticket.jpg');
		$this->assertEquals(201, $photo['status'], 'contrôle : la photo crée le justificatif');

		$page = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $photo['body']['id']]);
		$this->assertEquals(201, $page['status'], 'contrôle : la seconde page s\'ajoute');

		return $photo['body']['id'];

	}

	/**
	 * Les champs que la lecture rend, et eux seuls : le fichier, le dossier et ce que la lecture a relevé,
	 * jamais qui a déposé ou payé, l'e-mail qui l'a apporté, ni les rattachements à la comptabilité.
	 */
	const READ_FIELDS = [
		'id',
		'fileName', 'name', 'type', 'files', 'size', 'folder', 'status',
		'reading', 'nature', 'direction', 'thirdPartyName', 'number', 'date', 'dueDate', 'amount', 'amountDueForPayment', 'vatByRate', 'vatAutoLiquidation', 'currency', 'paymentMethod',
		'createdAt',
	];

	public function testProofReadReadsTheListAProofAndItsPages(): void {

		$id = $this->depositTwoPages();

		\api\ApiSetting::$devScopes = ['accounting.proof:read'];

		$list = $this->callApi('GET', 'proofList', get: ['ids' => [$id]]);
		$this->assertEquals(200, $list['status'], 'une clé qui ne porte que accounting.proof:read lit la liste');
		$this->assertEquals(1, $list['body']['count'] ?? NULL, 'qui compte le justificatif demandé');
		$this->assertEquals(self::READ_FIELDS, array_keys($list['body']['list'][0] ?? []), 'la liste rend les champs de la lecture, sans les pages');

		$read = $this->callApi('GET', 'proof/{id}', get: ['id' => $id]);
		$this->assertEquals(200, $read['status'], 'elle lit un justificatif');
		$this->assertEquals([...self::READ_FIELDS, 'pages'], array_keys($read['body']), 'avec ses pages, et rien d\'autre');
		$this->assertEquals('ticket.jpg', $read['body']['fileName'], 'sous son nom de dépôt');
		$this->assertEquals([1, 2], array_column($read['body']['pages'], 'position'), 'ses deux pages dans l\'ordre');
		$this->assertEquals(['position', 'type', 'size', 'available'], array_keys($read['body']['pages'][0]), 'chaque page dit son rang, son format, son poids et si elle est conservée');
		$this->assertTrue($read['body']['pages'][1]['available'], 'la page déposée est conservée');

		$cFile = FileLib::getByProof(ProofLib::getById($id));

		foreach($cFile as $eFile) {

			$download = $this->callApi('GET', 'proof/{id}/download', get: ['id' => $id, 'page' => $eFile['position']]);

			$this->assertEquals(200, $download['status'], 'la page '.$eFile['position'].' se télécharge');
			$this->assertTrue(FileLib::getContent($eFile) === $download['body'], 'la page '.$eFile['position'].' telle qu\'elle a été déposée');
			$this->assertEquals('image/jpeg', $download['contentType'] ?? NULL, 'la page '.$eFile['position'].' sous le type de son dépôt');

		}

		$first = $this->callApi('GET', 'proof/{id}/download', get: ['id' => $id]);
		$this->assertTrue(FileLib::getContent($cFile->first()) === $first['body'], 'sans rang, la première page');

	}

	/** Le mode de règlement relevé sort sous sa valeur d'enum, et vaut null quand la pièce n'en imprime pas. */
	public function testThePaymentMethodIsRead(): void {

		$withMethod = $this->deposit(self::getPdf());
		$this->assertEquals(201, $withMethod['status'], 'contrôle : le premier justificatif se dépose');

		$withoutMethod = $this->deposit(self::getJpeg(), 'ticket.jpg');
		$this->assertEquals(201, $withoutMethod['status'], 'contrôle : le second aussi');

		$eProof = ProofLib::getById($withMethod['body']['id'], ['id']);
		$eProof['paymentMethod'] = Proof::BILL_EXCHANGE;
		ProofLib::update($eProof, ['paymentMethod']); // Sans build() : le mode tel que la lecture le pose, sans le bit de correction que build() ajouterait.

		\api\ApiSetting::$devScopes = ['accounting.proof:read'];

		$list = $this->callApi('GET', 'proofList', get: ['ids' => [$withMethod['body']['id'], $withoutMethod['body']['id']]]);
		$this->assertEquals(200, $list['status'], 'contrôle : la liste se lit');

		$methods = array_column($list['body']['list'], 'paymentMethod', 'id');
		$this->assertEquals('bill-exchange', $methods[$withMethod['body']['id']] ?? NULL, 'la liste rend le mode relevé, sous sa valeur d\'enum');
		$this->assertTrue(array_key_exists($withoutMethod['body']['id'], $methods) and $methods[$withoutMethod['body']['id']] === NULL, 'et null pour un justificatif sans mode');

		$read = $this->callApi('GET', 'proof/{id}', get: ['id' => $withMethod['body']['id']]);
		$this->assertEquals('bill-exchange', $read['body']['paymentMethod'] ?? NULL, 'la fiche le rend aussi');

	}

	/** Un retrait et une remise d'espèces sortent sous leur valeur d'enum. */
	public function testACashMovementIsReadUnderItsNature(): void {

		$withdrawal = $this->deposit(self::getPdf());
		$deposit = $this->deposit(self::getJpeg(), 'ticket.jpg');

		foreach([[$withdrawal, Proof::CASH_WITHDRAWAL], [$deposit, Proof::CASH_DEPOSIT]] as [$response, $nature]) {
			$eProof = ProofLib::getById($response['body']['id'], ['id']);
			$eProof['nature'] = $nature;
			$eProof['thirdPartyName'] = 'Banque du décor';
			$eProof['paymentMethod'] = Proof::CARD;
			$eProof['vatByRate'] = [['rate' => 20.0, 'amount' => 2.0]];
			ProofLib::update($eProof, ['nature', 'thirdPartyName', 'paymentMethod', 'vatByRate']); // Sans build() : des valeurs lues puis une nature corrigée, que la fiche ne laisse plus corriger ensemble.
		}

		\api\ApiSetting::$devScopes = ['accounting.proof:read'];

		$list = $this->callApi('GET', 'proofList', get: ['ids' => [$withdrawal['body']['id'], $deposit['body']['id']]]);
		$natures = array_column($list['body']['list'], 'nature', 'id');

		$this->assertEquals('cash-withdrawal', $natures[$withdrawal['body']['id']] ?? NULL, 'la liste rend le retrait sous sa valeur d\'enum');
		$this->assertEquals('cash-deposit', $natures[$deposit['body']['id']] ?? NULL, 'et la remise');

		$this->assertEquals([NULL, NULL], array_values(array_column($list['body']['list'], 'thirdPartyName')), 'sans le tiers lu, masqué comme à l\'écran');

		$read = $this->callApi('GET', 'proof/{id}', get: ['id' => $deposit['body']['id']]);
		$this->assertEquals('cash-deposit', $read['body']['nature'] ?? NULL, 'la fiche aussi');
		$this->assertTrue(array_key_exists('thirdPartyName', $read['body']) and $read['body']['thirdPartyName'] === NULL, 'sans tiers');
		$this->assertEquals(['vatByRate' => NULL, 'paymentMethod' => NULL], array_intersect_key($read['body'], ['paymentMethod' => TRUE, 'vatByRate' => TRUE]), 'ni règlement ni TVA, masqués comme à l\'écran');

		$eProof = ProofLib::getById($deposit['body']['id'], ['id']);
		$eProof['nature'] = Proof::RECEIPT;
		ProofLib::update($eProof, ['nature']);

		$read = $this->callApi('GET', 'proof/{id}', get: ['id' => $deposit['body']['id']]);
		$this->assertEquals('Banque du décor', $read['body']['thirdPartyName'] ?? NULL, 'la nature rendue à un ticket, le tiers lu revient');
		$this->assertEquals(['card', 2.0], [$read['body']['paymentMethod'] ?? NULL, $read['body']['vatByRate'][0]['amount'] ?? NULL], 'et le règlement et la TVA lus');

	}

	/** Un avis de versement sort sous sa valeur d'enum, en recette, avec son tiers, sans TVA, échéance ni mode de règlement. */
	public function testAPaymentNoticeIsReadUnderItsNature(): void {

		$notice = $this->deposit(self::getPdf());

		$eProof = ProofLib::getById($notice['body']['id'], ['id']);
		$eProof['nature'] = Proof::PAYMENT_NOTICE;
		$eProof['direction'] = Proof::IN;
		$eProof['thirdPartyName'] = 'Agence des aides du décor';
		$eProof['paymentMethod'] = Proof::TRANSFER;
		$eProof['dueDate'] = '2026-11-30';
		$eProof['vatByRate'] = [['rate' => 20.0, 'amount' => 2.0]];
		ProofLib::update($eProof, ['nature', 'direction', 'thirdPartyName', 'paymentMethod', 'dueDate', 'vatByRate']); // Sans build() : des valeurs lues sous une autre nature puis une nature corrigée, que la fiche ne laisse plus corriger ensemble.

		\api\ApiSetting::$devScopes = ['accounting.proof:read'];

		$read = $this->callApi('GET', 'proof/{id}', get: ['id' => $notice['body']['id']]);

		$this->assertEquals('payment-notice', $read['body']['nature'] ?? NULL, 'la fiche rend l\'avis sous sa valeur d\'enum');
		$this->assertEquals('out', $read['body']['direction'] ?? NULL, 'en recette, quel que soit le sens écrit avec la nature');
		$this->assertEquals('Agence des aides du décor', $read['body']['thirdPartyName'] ?? NULL, 'avec son tiers, l\'organisme qui verse');
		$this->assertEquals(
			['dueDate' => NULL, 'vatByRate' => NULL, 'vatAutoLiquidation' => NULL, 'paymentMethod' => NULL],
			array_intersect_key($read['body'], ['dueDate' => TRUE, 'vatByRate' => TRUE, 'vatAutoLiquidation' => TRUE, 'paymentMethod' => TRUE]),
			'ni échéance, ni règlement, ni TVA, masqués comme à l\'écran'
		);

		$list = $this->callApi('GET', 'proofList', get: ['ids' => [$notice['body']['id']]]);
		$this->assertEquals(['payment-notice'], array_column($list['body']['list'], 'nature'), 'la liste aussi');

	}

	public function testTheListFilters(): void {

		$insurance = $this->callApi('POST', 'proof', body: ['fileName' => 'assurance.pdf', 'content' => base64_encode(self::getPdf()), 'folder' => 'insurance']);
		$this->assertEquals(201, $insurance['status'], 'contrôle : le justificatif se range en assurance');

		$other = $this->deposit(self::getPdf());
		$this->assertEquals(201, $other['status'], 'contrôle : un autre hors dossier');

		$ids = [$insurance['body']['id'], $other['body']['id']];

		$folder = $this->callApi('GET', 'proofList', get: ['ids' => $ids, 'folder' => 'insurance']);
		$this->assertEquals([$insurance['body']['id']], array_column($folder['body']['list'], 'id'), 'le dossier ne garde que ce qu\'il range');

		$payroll = $this->callApi('GET', 'proofList', get: ['ids' => $ids, 'folder' => 'payroll']);
		$this->assertEquals(0, $payroll['body']['count'], 'un autre dossier n\'en garde aucun');

		$active = $this->callApi('GET', 'proofList', get: ['ids' => $ids, 'status' => 'active']);
		$this->assertEquals(2, $active['body']['count'], 'les deux sont actifs');

		$deleted = $this->callApi('GET', 'proofList', get: ['ids' => $ids, 'status' => 'deleted']);
		$this->assertEquals(0, $deleted['body']['count'], 'aucun dans la corbeille');

		$eProofDeleted = ProofLib::getById($other['body']['id'], ['id']);
		$eProofDeleted['status'] = Proof::DELETED;

		// Sans build() : le statut n'est pas un champ de formulaire, et le décor veut la seule corbeille,
		// sans les rattachements et les fichiers que la suppression du Lib éprouve ailleurs.
		Proof::model()->select(['status'])->update($eProofDeleted);

		$byDefault = $this->callApi('GET', 'proofList', get: ['ids' => $ids]);
		$this->assertEquals([$insurance['body']['id']], array_column($byDefault['body']['list'], 'id'), 'sans filtre, la corbeille ne sort pas');

		$deleted = $this->callApi('GET', 'proofList', get: ['ids' => $ids, 'status' => 'deleted']);
		$this->assertEquals([$eProofDeleted['id']], array_column($deleted['body']['list'], 'id'), 'status=deleted la rend');

		$read = $this->callApi('GET', 'proof/{id}', get: ['id' => $eProofDeleted['id']]);
		$this->assertEquals(200, $read['status'], 'la fiche d\'un id connu reste ouverte');
		$this->assertEquals('deleted', $read['body']['status'], 'avec son statut');

		$download = $this->callApi('GET', 'proof/{id}/download', get: ['id' => $eProofDeleted['id']]);
		$this->assertEquals(200, $download['status'], 'son téléchargement aussi');

		$invalid = $this->callApi('GET', 'proofList', get: ['folder' => 'cuisine']);
		$this->assertEquals(400, $invalid['status'], 'un dossier inconnu est refusé');

	}

	/**
	 * `accounting:read` ouvre `accounting.proof:read` (décidé le 2026-11-04) et lit les justificatifs, mode pour
	 * mode : ni une écriture sans sa lecture, ni le dépôt seul n'ouvrent la lecture. Une clé `accounting.proof:write`
	 * émise avant `accounting.proof:read` dépose sans lire.
	 */
	public function testProofReadOrAccountingReadReads(): void {

		$id = $this->depositTwoPages();

		\api\ApiSetting::$devScopes = ['accounting:read'];

		foreach([['proofList', []], ['proof/{id}', ['id' => $id]], ['proof/{id}/download', ['id' => $id]]] as [$route, $get]) {
			$response = $this->callApi('GET', $route, get: $get);
			$this->assertEquals(200, $response['status'], 'accounting:read lit '.$route);
		}

		foreach([['accounting:write'], ['accounting.proof:write']] as $scopes) {

			\api\ApiSetting::$devScopes = $scopes;

			$label = implode(' et ', $scopes);

			foreach([['proofList', []], ['proof/{id}', ['id' => $id]], ['proof/{id}/download', ['id' => $id]]] as [$route, $get]) {

				$response = $this->callApi('GET', $route, get: $get);
				$this->assertEquals(403, $response['status'], $label.' ne lit pas '.$route);
				$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, $label.', faute de accounting.proof:read sur '.$route);

			}

		}

	}

	/**
	 * Une clé émise sous l'ancien nom des justificatifs (`ApiSetting::SCOPE_NAMES_RENAMED`) garde ce qu'elle
	 * ouvrait, et rien de plus : l'ancien nom vaut pour l'usage, pas pour le reste de la comptabilité.
	 */
	public function testRenamedScopesKeepTheirRoutes(): void {

		$id = $this->depositTwoPages();

		\api\ApiSetting::$devScopes = ['proof:read'];

		$this->assertEquals(200, $this->callApi('GET', 'proofList', get: ['ids' => [$id]])['status'], 'proof:read lit la liste');
		$this->assertEquals(200, $this->callApi('GET', 'proof/{id}', get: ['id' => $id])['status'], 'et un justificatif');

		$read = $this->callApi('GET', 'operationList');
		$this->assertEquals(403, $read['status'], 'proof:read ne lit pas les écritures');
		$this->assertEquals('scope_not_allowed', $read['body'][0]['code'] ?? NULL, 'faute de accounting.entries:read ou accounting:read');

		\api\ApiSetting::$devScopes = ['proof:write'];

		$response = $this->deposit(self::getJpeg(), 'ticket.jpg');
		$this->assertEquals(201, $response['status'], 'proof:write dépose');
		$this->assertEquals(['id' => $response['body']['id']], $response['body'], 'sans proof:read, la réponse ne rend que l\'identifiant');

		$journal = $this->callApi('POST', 'journalCode', body: []);
		$this->assertEquals(403, $journal['status'], 'proof:write n\'écrit rien d\'autre de la comptabilité');

	}

	public function testReadRefusals(): void {

		$id = $this->depositTwoPages();

		\api\ApiSetting::$devScopes = ['accounting.proof:read'];

		$missing = $this->callApi('GET', 'proof/{id}', get: ['id' => 999999999]);
		$this->assertEquals(404, $missing['status'], 'un identifiant inconnu rend 404');

		$missingDownload = $this->callApi('GET', 'proof/{id}/download', get: ['id' => 999999999]);
		$this->assertEquals(404, $missingDownload['status'], 'son téléchargement aussi');

		$noPage = $this->callApi('GET', 'proof/{id}/download', get: ['id' => $id, 'page' => 3]);
		$this->assertEquals(404, $noPage['status'], 'une page que le justificatif ne porte pas rend 404');

		$outOfRange = $this->callApi('GET', 'proof/{id}/download', get: ['id' => $id, 'page' => ProofSetting::MAX_FILES + 1]);
		$this->assertEquals(400, $outOfRange['status'], 'un rang au-delà de quinze est refusé');

		ProofLib::erase(ProofLib::getById($id));

		$erased = $this->callApi('GET', 'proof/{id}/download', get: ['id' => $id]);
		$this->assertEquals(412, $erased['status'], 'une page effacée ne se télécharge plus');
		$this->assertEquals('no_content', $erased['body'][0]['code'] ?? NULL, 'faute de fichier conservé');

		$read = $this->callApi('GET', 'proof/{id}', get: ['id' => $id]);
		$this->assertEquals([FALSE, FALSE], array_column($read['body']['pages'], 'available'), 'et la fiche le dit page par page');

	}

	public function testPages(): void {

		$photo = $this->deposit(self::getJpeg(), 'ticket.jpg');
		$this->assertEquals(201, $photo['status'], 'contrôle : la photo crée le justificatif');

		$id = $photo['body']['id'];

		$page = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $id]);
		$this->assertEquals(201, $page['status'], 'une photo de plus devient la page 2');
		$this->assertEquals(2, $page['body']['files'] ?? NULL, 'que la fiche compte');
		$this->assertEquals(2, FileLib::getByProof(ProofLib::getById($id))->count(), 'et que la base porte');

		$pdfPage = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getPdf())], get: ['id' => $id]);
		$this->assertEquals(400, $pdfPage['status'], 'un PDF ne devient pas une page');
		$this->assertEquals('File::content.page', $pdfPage['body'][0]['code'] ?? NULL, 'par l\'étape de la page');

		for($position = 3; $position <= ProofSetting::MAX_FILES; $position++) {
			$this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $id]);
		}

		$this->assertEquals(ProofSetting::MAX_FILES, FileLib::getByProof(ProofLib::getById($id))->count(), 'contrôle : le justificatif porte ses quinze pages');

		$full = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $id]);
		$this->assertEquals(412, $full['status'], 'la seizième page est refusée');
		$this->assertEquals(ProofSetting::MAX_FILES, FileLib::getByProof(ProofLib::getById($id))->count(), 'sans rien ajouter');

		$pdf = $this->deposit(self::getPdf());
		$onPdf = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $pdf['body']['id']]);
		$this->assertEquals(412, $onPdf['status'], 'un justificatif PDF ne reçoit pas de page');

		$missing = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => 999999999]);
		$this->assertEquals(404, $missing['status'], 'un identifiant inconnu rend 404');

	}

	public function testPagesOnlyOnProofsDepositedByTheApi(): void {

		$photo = $this->deposit(self::getJpeg(), 'ticket.jpg');
		$this->assertEquals(201, $photo['status'], 'contrôle : la photo crée le justificatif');

		$eProof = ProofLib::getById($photo['body']['id'], ['id']);
		$eProof['createdBy'] = (\api\ApiSetting::$devAccessTokenUser)($this->eStructure['id']);

		// Sans build() : le décor veut un justificatif déposé à l'écran par un membre, ce que createdBy dit
		// et qu'aucun formulaire ne pose, la colonne étant remplie par le cadriciel à la création.
		Proof::model()->select(['createdBy'])->update($eProof);

		$page = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $eProof['id']]);
		$this->assertEquals(404, $page['status'], 'un justificatif déposé par un membre répond comme un identifiant absent');
		$this->assertFalse(isset($page['body']['name']), 'sans rien dire de sa fiche');
		$this->assertEquals(1, FileLib::getByProof(ProofLib::getById($eProof['id']))->count(), 'et sans page de plus');

		$invalid = $this->callApi('POST', 'proof/{id}/file', body: '{', get: ['id' => $eProof['id']]);
		$this->assertEquals(404, $invalid['status'], 'un corps invalide répond de même, sans dire que l\'identifiant existe');

	}

	/**
	 * La réponse se lit sur le scope du jeton et non sur l'origine du justificatif : le renvoi porte ici
	 * sur le dépôt d'une autre clé, que `isDepositedByApi()` ne distingue pas du sien.
	 */
	public function testWithoutProofReadADepositReturnsOnlyItsId(): void {

		$content = self::getPdf();

		$other = $this->deposit($content);
		$this->assertEquals(201, $other['status'], 'contrôle : une clé qui lit a déposé ce fichier');
		$this->assertTrue(isset($other['body']['reading']), 'contrôle : et a reçu sa fiche');

		\api\ApiSetting::$devScopes = ['accounting.proof:write'];

		$new = $this->deposit(self::getJpeg(), 'ticket.jpg');
		$this->assertEquals(201, $new['status'], 'un dépôt neuf crée le justificatif');
		$this->assertEquals(['id' => $new['body']['id']], $new['body'], 'et ne rend que son identifiant');

		$again = $this->deposit($content);
		$this->assertEquals(200, $again['status'], 'le fichier d\'une autre clé est déjà déposé');
		$this->assertEquals(['id' => $other['body']['id']], $again['body'], 'la réponse ne rend pas sa fiche');

		$page = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $new['body']['id']]);
		$this->assertEquals(201, $page['status'], 'une page s\'ajoute');
		$this->assertEquals(['id' => $new['body']['id']], $page['body'], 'et ne rend que l\'identifiant');

	}

	public function testTheFileOfAMemberReturnsItsProofToAKeyThatReads(): void {

		$content = self::getPdf();

		$first = $this->deposit($content);
		$this->assertEquals(201, $first['status'], 'contrôle : le dépôt crée le justificatif');

		$eProof = ProofLib::getById($first['body']['id'], ['id']);
		$eProof['createdBy'] = (\api\ApiSetting::$devAccessTokenUser)($this->eStructure['id']);

		// Sans build() : le décor veut un justificatif déposé à l'écran par un membre, ce que createdBy dit
		// et qu'aucun formulaire ne pose, la colonne étant remplie par le cadriciel à la création.
		Proof::model()->select(['createdBy'])->update($eProof);

		$count = $this->countProofs();

		$again = $this->deposit($content);
		$this->assertEquals(200, $again['status'], 'le fichier d\'un membre est déjà déposé');
		$this->assertEquals($eProof['id'], $again['body']['id'], 'la réponse rend le justificatif qui le porte');
		$this->assertTrue(isset($again['body']['reading']), 'avec sa fiche, que la clé lit de toute façon');
		$this->assertEquals($count, $this->countProofs(), 'sans second justificatif');

		\api\ApiSetting::$devScopes = ['accounting.proof:write'];

		$withoutRead = $this->deposit($content);
		$this->assertEquals(200, $withoutRead['status'], 'une clé de dépôt le retrouve aussi');
		$this->assertEquals(['id' => $eProof['id']], $withoutRead['body'], 'sans rien lire de sa fiche');

	}

	public function testTheErasedFileOfAMemberIsNotGivenBack(): void {

		$content = self::getPdf();

		$first = $this->deposit($content);
		$this->assertEquals(201, $first['status'], 'contrôle : le dépôt crée le justificatif');

		$eProof = ProofLib::getById($first['body']['id'], ['id']);
		$eProof['createdBy'] = (\api\ApiSetting::$devAccessTokenUser)($this->eStructure['id']);

		// Sans build() : le décor veut un justificatif déposé à l'écran par un membre, ce que createdBy dit
		// et qu'aucun formulaire ne pose, la colonne étant remplie par le cadriciel à la création.
		Proof::model()->select(['createdBy'])->update($eProof);

		ProofLib::erase(ProofLib::getById($eProof['id']));

		$this->assertTrue(FileLib::getByContent($content)['hash'] === NULL, 'contrôle : son fichier est effacé');

		$count = $this->countProofs();
		$countFiles = File::model()->count();

		$again = $this->deposit($content);
		$this->assertEquals(200, $again['status'], 'le fichier d\'un membre est retrouvé');
		$this->assertEquals($eProof['id'], $again['body']['id'], 'la réponse rend le justificatif qui le porte');
		$this->assertTrue(FileLib::getByContent($content)['hash'] === NULL, 'son fichier reste effacé, la clé n\'écrit pas sur le justificatif d\'un membre');
		$this->assertEquals($count, $this->countProofs(), 'sans second justificatif');
		$this->assertEquals($countFiles, File::model()->count(), 'ni fichier de plus');

	}

	/**
	 * Un dépôt part à la lecture sans écran : tant que le créateur de la clé n'a pas accepté les dernières CGU et
	 * CGV, les deux dépôts sont refusés avant toute écriture, et ne le sont plus une fois qu'il les a acceptées sur
	 * la page des clés. Une version neuve des CGU, déclarée le temps du cas, le met en attente sans rien écrire ; son
	 * acceptation, en base commune, passe par la même connexion et s'annule avec la transaction du cas.
	 */
	public function testTheKeyCreatorAcceptsBeforeProofsAreRead(): void {

		$this->assertTrue($this->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ), 'contrôle du décor : la structure a la lecture des justificatifs');

		$tosInitial = \user\UserSetting::$tos;
		$popupInitial = \user\TosLib::$popup;
		$featureInitial = \user\TosLib::$feature;

		\user\UserSetting::$tos[array_key_last(\user\UserSetting::$tos) + 1] = '2026-11-16';
		\user\TosLib::$feature = TRUE;

		try {

			$id = $this->deposit(self::getJpeg(), 'ticket.jpg')['body']['id'] ?? NULL;

			\user\TosLib::$popup = FALSE;

			$closed = $this->deposit(self::getPdf());
			$this->assertEquals(201, $closed['status'], 'le texte hors ligne, le dépôt passe : aucun écran ne pourrait accepter');

			\user\TosLib::$popup = TRUE;

			$before = $this->countProofs();
			$countFiles = File::model()->count();

			$refused = $this->deposit(self::getPdf());
			$this->assertEquals(412, $refused['status'], 'le créateur en attente, le dépôt est refusé');
			$this->assertEquals('tos_pending', $refused['body'][0]['code'] ?? NULL, 'pour cette raison');

			$page = $this->callApi('POST', 'proof/{id}/file', body: ['content' => base64_encode(self::getJpeg())], get: ['id' => $id]);
			$this->assertEquals(412, $page['status'], 'une page de plus aussi');
			$this->assertEquals('tos_pending', $page['body'][0]['code'] ?? NULL, 'pour la même raison');

			$this->assertEquals($before, $this->countProofs(), 'sans rien écrire');
			$this->assertEquals($countFiles, File::model()->count(), 'ni fichier');

			$eUserCreator = $this->getAdmin();
			\user\ConnectionLib::setOnline($eUserCreator);
			\user\TosLib::acceptOnFeature($eUserCreator, \user\Tos::PROOF_API);
			\user\ConnectionLib::setOnline(new \user\User());

			$accepted = $this->deposit(self::getPdf());
			$this->assertEquals(201, $accepted['status'], 'acceptées sur la page des clés, le dépôt passe');

		} finally {

			\user\UserSetting::$tos = $tosInitial;
			\user\TosLib::$popup = $popupInitial;
			\user\TosLib::$feature = $featureInitial;

		}

	}

}
?>
