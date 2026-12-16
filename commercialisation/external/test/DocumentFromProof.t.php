<?php
namespace external;

/**
 * La vente créée depuis un justificatif lu comme une vente (« Créer la vente » de sa fiche, chantier
 * ticket-balance, lot justificatif-vente) : le document copie les fichiers du justificatif et le cite
 * (`Document.proof`), un second envoi mène au premier document, le justificatif retrouve son document
 * (`DocumentLib::getByProofs()`) et l'en-tête de la fiche nomme le justificatif à qui lit la comptabilité.
 * Aucune lecture ne part : la file reçoit la tâche, que le cas ne joue pas.
 *
 * Lancement : dev/test package=external file=DocumentFromProof
 */
class DocumentFromProofTest extends ImportFixtureTest {

	private array $cMemberInitial;

	public function setUp(): void {

		parent::setUp();

		// Le justificatif écrit son fichier sur le disque, que l'annulation de la transaction ne défait pas
		\proof\StoredFileTest::record();

		$this->cMemberInitial = self::getMemberCache()->getValue();

	}

	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberInitial);

		parent::tearDown();

		\proof\StoredFileTest::clear();

	}

	public function testTheDocumentIsCreatedFromTheProof(): void {

		$this->setClock(self::NOW);

		$eProof = $this->createProof(2);

		$this->assertEquals(0, $this->countQueries(fn() => $this->assertTrue(DocumentLib::getByProofs(new \Collection())->empty(), 'aucun justificatif, aucun document')), 'sans requête');

		$this->assertTrue(DocumentLib::getByProofs(new \Collection([$eProof]))->empty(), 'le justificatif n\'a pas encore de document');

		$tasks = $this->countTasks();

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'external/document:doCreateFromProof', ['proof' => $eProof['id']]), 'la vente se crée et sa fiche s\'ouvre');

		$cDocument = Document::model()
			->select(Document::getSelection())
			->whereProof($eProof)
			->getCollection();

		$this->assertEquals(1, $cDocument->count(), 'un document cite le justificatif');

		$eDocument = $cDocument->first();

		$this->assertEquals(Document::READING, $eDocument['status'], 'il part en lecture');
		$this->assertEquals($tasks + 1, $this->countTasks(), 'sa lecture attend dans la file');
		$this->assertTrue(
			\selling\ExternalRegister::model()
				->whereStructure($this->eStructure)
				->whereDocument($eDocument['id'])
				->exists(),
			'le registre l\'inscrit, une fois la transaction du verrou validée'
		);

		$cFileProof = \proof\FileLib::getByProof($eProof);
		$cFile = FileLib::getByDocument($eDocument, withContent: TRUE);

		$this->assertEquals(2, $cFile->count(), 'les deux pages du justificatif sont copiées');
		$this->assertEquals([0, 1], array_values($cFile->getColumn('position')), 'dans leur ordre');
		$this->assertEquals(
			array_values($cFileProof->makeArray(fn(\proof\File $eFileProof) => \proof\FileLib::getContent($eFileProof))),
			array_values($cFile->getColumn('content')),
			'avec le contenu du justificatif'
		);
		$this->assertEquals([File::PNG, File::PNG], array_values($cFile->getColumn('type')), 'leur type relu dans le contenu');
		$this->assertTrue(array_intersect($cFile->getColumn('hash'), $cFileProof->getColumn('hash')) === [], 'des fichiers à eux, que le ménage du document efface sans toucher au justificatif');

		$cDocumentByProof = DocumentLib::getByProofs(new \Collection([$eProof]));

		$this->assertEquals([$eProof['id']], array_keys($cDocumentByProof->getArrayCopy()), 'le justificatif retrouve son document, indexé par son id');
		$this->assertEquals($eDocument['id'], $cDocumentByProof[$eProof['id']]['id']);

		$eDocumentByProof = $cDocumentByProof[$eProof['id']];

		$this->assertEquals($this->getAdmin()['firstName'], $eDocumentByProof['createdBy']['firstName'], 'avec l\'auteur que l\'historique nomme');
		$this->assertTrue($eDocumentByProof['createdBy']->offsetExists('lastName'), 'prénom et nom');
		$this->assertTrue(str_contains(new DocumentUi()->getState($eDocumentByProof), 'En lecture'), 'et son état');
		$this->assertEquals('Document du '.\util\DateUi::numeric(substr(self::NOW, 0, 10), \util\DateUi::DATE), DocumentUi::getName($eDocumentByProof), 'et un nom qui se lit sur la fiche du justificatif, avec sa date et non l\'heure du dépôt');
		$this->assertTrue(str_ends_with(DocumentUi::url($eDocumentByProof), '/vente-externe/'.$eDocument['id']), 'et son adresse');

	}

	/**
	 * Un double clic ne crée qu'un document et ne paie qu'une lecture : le second envoi mène au premier. Un
	 * document abandonné rend au justificatif sa vente à créer.
	 */
	public function testASecondSendLeadsToTheFirstDocument(): void {

		$this->setClock(self::NOW);

		$eProof = $this->createProof(1);

		$eDocumentFirst = DocumentLib::createFromProof($eProof);

		$tasks = $this->countTasks();

		$this->assertEquals($eDocumentFirst['id'], DocumentLib::createFromProof($eProof)['id'], 'le second envoi rend le premier document');
		$this->assertEquals(1, Document::model()->whereProof($eProof)->count(), 'sans second document');
		$this->assertEquals($tasks, $this->countTasks(), 'ni seconde lecture');

		$eDocumentFirst = Document::model()
			->select(['id', 'status', 'sheet'])
			->whereId($eDocumentFirst['id'])
			->get();

		DocumentLib::abandon($eDocumentFirst);

		$this->assertTrue(DocumentLib::getByProofs(new \Collection([$eProof]))->empty(), 'un document abandonné ne compte plus');

		DocumentLib::createFromProof($eProof);

		$cDocumentByProof = DocumentLib::getByProofs(new \Collection([$eProof]));

		$this->assertEquals(2, Document::model()->whereProof($eProof)->count(), 'le justificatif crée de nouveau sa vente');
		$this->assertTrue($cDocumentByProof[$eProof['id']]['id'] !== $eDocumentFirst['id'], 'et retrouve le document neuf, pas l\'abandonné');

	}

	/**
	 * Un document lu reçoit de quoi dire son état comme sur sa fiche, et le plus récent l'emporte.
	 */
	public function testTheReadDocumentSaysItsState(): void {

		$this->setClock(self::NOW);

		$eProof = $this->createProof(1);

		$eDocumentOld = $this->createDocument();
		$eDocumentRead = $this->createDocument(header: ['rapport' => '20261003002'] + self::HEADER);

		// Le lien que pose « Créer la vente », écrit sans `build()` qui ne le construit jamais, posé ici sur des documents lus par la lecture simulée
		Document::model()->whereId('IN', [$eDocumentOld['id'], $eDocumentRead['id']])->update(['proof' => $eProof['id']]);
		Document::model()->whereId($eDocumentOld['id'])->update(['createdAt' => '2026-10-04 10:00:00']);

		$eDocumentByProof = DocumentLib::getByProofs(new \Collection([$eProof]))[$eProof['id']];

		$this->assertEquals($eDocumentRead['id'], $eDocumentByProof['id'], 'le plus récent');
		$this->assertTrue($eDocumentByProof->offsetExists('control'), 'lu, il porte son contrôle');
		$this->assertTrue(str_contains(new DocumentUi()->getState($eDocumentByProof), 'badge'), 'et dit son état');
		$this->assertTrue(str_starts_with(DocumentUi::getName($eDocumentByProof), 'Ticket de balance'), 'et son nom de document lu');
		$this->assertEquals($this->getAdmin()['firstName'], $eDocumentByProof['createdBy']['firstName'], 'avec l\'auteur que l\'historique nomme');
		$this->assertTrue($eDocumentByProof['createdBy']->offsetExists('lastName'), 'prénom et nom');

		$this->assertEquals(0, $this->countQueries(fn() => $this->assertTrue(DocumentLib::getByProofs(new \Collection())->empty(), 'aucun justificatif, aucun document')), 'sans requête');

	}

	/**
	 * Le contenu qu'un stockage ne rend plus refuse la création, sans rien écrire.
	 */
	public function testAMissingFileRefuses(): void {

		$eProof = $this->createProof(2);

		// Un fichier que le stockage ne rend plus : aucun geste du produit ne le fabrique sur un justificatif conservé
		\proof\File::model()
			->whereProof($eProof)
			->wherePosition(2)
			->update(['hash' => NULL]);

		$fw = new \FailWatch();

		$eDocument = DocumentLib::createFromProof($eProof);

		$this->assertTrue($eDocument->empty() and $fw->has('Document::proofContent'), 'la création est refusée, lu : '.json_encode($fw->get()));
		$this->assertEquals(0, Document::model()->whereProof($eProof)->count(), 'et rien n\'est écrit');

	}

	/**
	 * La route ne crée rien depuis un justificatif qui n'est pas une vente, qu'on ne lit pas, ou que la base
	 * de la structure connectée ne porte pas.
	 */
	public function testTheRouteGuards(): void {

		$eProof = $this->createProof(1);

		$eProofMissing = \proof\Proof::model()->select('id')->sort(['id' => SORT_DESC])->get();

		$this->assertEquals(\NotExistsAction::class, $this->executePage('POST', 'external/document:doCreateFromProof', ['proof' => $eProofMissing['id'] + 1000]), 'un justificatif que la base de la structure ne porte pas, celui d\'une autre structure');

		// Le sens que « Corriger » poserait, écrit sans `build()`, que la garde de la route est seule à juger ici
		\proof\Proof::model()->whereId($eProof['id'])->update(['direction' => \proof\Proof::IN]);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'external/document:doCreateFromProof', ['proof' => $eProof['id']]), 'un achat');

		\proof\Proof::model()->whereId($eProof['id'])->update(['direction' => \proof\Proof::OUT]);

		$this->connectAs(accounting: \structure\Role::DENIED, selling: TRUE);

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('POST', 'external/document:doCreateFromProof', ['proof' => $eProof['id']]), 'qui vend sans lire la comptabilité');

		$this->connectAs(accounting: \structure\Role::FULL, selling: FALSE);

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('POST', 'external/document:doCreateFromProof', ['proof' => $eProof['id']]), 'qui lit la comptabilité sans vendre');

		$this->assertEquals(0, Document::model()->whereProof($eProof)->count(), 'aucun document');

	}

	/**
	 * L'en-tête de la fiche nomme le justificatif d'origine, en lien vers sa fiche, à qui lit la comptabilité.
	 */
	public function testTheHeaderNamesTheProof(): void {

		$this->setClock(self::NOW);

		$eProof = $this->createProof(1);

		// Un nom donné par la structure, qui porte du balisage : `build()` le laisserait passer, l'encodage est l'objet du cas
		\proof\Proof::model()->whereId($eProof['id'])->update(['name' => 'Z <b>118</b>']);

		DocumentLib::createFromProof($eProof);

		$getHeader = function() use($eProof): string {

			$eDocument = Document::model()
				->select(Document::getSelection())
				->whereProof($eProof)
				->get();

			$eDocument['photos'] = 1;

			DocumentLib::fillProof($eDocument);

			return new DocumentUi()->getHeader($eDocument, '');

		};

		$header = $getHeader();

		$this->assertTrue(str_contains($header, 'Depuis le justificatif <a href="'.\proof\ProofUi::url($eProof).'">Z &lt;b&gt;118&lt;/b&gt;</a>'), 'le nom, encodé, mène à la fiche du justificatif : '.$header);

		$this->connectAs(accounting: \structure\Role::DENIED, selling: TRUE);

		$this->assertFalse(str_contains($getHeader(), 'justificatif'), 'qui ne lit pas la comptabilité ne voit pas le justificatif');

		$eDocumentDeposited = new Document(['customer' => $this->getCustomer()]);
		DocumentLib::create($eDocumentDeposited, new \Collection([FileLib::build(base64_decode(self::PNG), 0)]));

		$eDocumentDeposited = $this->getDocument($eDocumentDeposited);
		$eDocumentDeposited['photos'] = 1;

		DocumentLib::fillProof($eDocumentDeposited);

		$this->assertTrue($eDocumentDeposited['proof']->empty(), 'un document déposé n\'a pas de justificatif');

	}

	/**
	 * Un justificatif de `$pages` photos, lu comme un ticket de caisse de la structure. La lecture n'est pas
	 * jouée : ses valeurs se posent par le modèle, l'état que seule une lecture facturée fabriquerait.
	 */
	private function createProof(int $pages): \proof\Proof {

		$fw = new \FailWatch();

		$eFile = new \proof\File();
		$eFile->build(['content'], ['content' => $this->getPng(0)], new \PropertyList('create', 'attach'));

		$eProof = new \proof\Proof([
			'eStructure' => \structure\Structure::getConnected(),
		]);
		$eProof->build(\proof\ProofLib::getPropertiesCreate(), ['fileName' => 'ticket.png'], new \PropertyList('create'));

		$fw->validate();

		\proof\ProofLib::create($eProof, $eFile, read: FALSE);

		// Les pages suivantes comme « Ajouter une page » les ajoute, chacune d'un contenu distinct pour que l'ordre se vérifie
		for($position = 2; $position <= $pages; $position++) {

			$eFileNext = new \proof\File(['proof' => $eProof]);
			$eFileNext->build(['content'], ['content' => $this->getPng($position)], new \PropertyList('create', 'attach'));

			$fw->validate();

			\proof\FileLib::create($eFileNext);

		}

		// L'état que seule une lecture facturée pose : `build()` ne construit pas ces valeurs, que la lecture écrit
		\proof\Proof::model()
			->whereId($eProof['id'])
			->update([
				'reading' => \proof\Proof::READ,
				'direction' => \proof\Proof::OUT,
				'nature' => \proof\Proof::RECEIPT,
			]);

		return \proof\ProofLib::getById($eProof['id'], ['id', 'status', 'reading', 'direction', 'nature', 'type', 'erasedAt', 'files']);

	}

	/** Un PNG d'un pixel, distinct par `$salt` grâce à un bloc texte, que `finfo` lit toujours comme un PNG. */
	private function getPng(int $salt): string {

		$png = base64_decode(self::PNG);

		$text = 'Comment'."\0".'page '.$salt;
		$chunk = pack('N', strlen($text)).'tEXt'.$text.pack('N', crc32('tEXt'.$text));

		// Le bloc texte se glisse avant IEND, les 12 derniers octets
		return substr($png, 0, -12).$chunk.substr($png, -12);

	}

	private function countTasks(): int {

		return \queue\Task::model()
			->whereReference(static::STRUCTURE)
			->whereAction(ReadLib::TREAT)
			->count();

	}

	/** La requête jouée par `\Page::execute()`, comme `\loan\ReadingFixtureTest::executePage()`. */
	private function executePage(string $method, string $path, array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		$request = array_map(strval(...), $input) + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		if($method === 'GET') {
			[$_GET, $_POST] = [$request, []];
		} else {
			[$_GET, $_POST] = [[], $request];
		}
		$_REQUEST = $request;

		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	/** Un membre au rôle donné, posé dans le cache de `MemberLib` comme `\loan\ReadingFixtureTest::connectAs()`. */
	private function connectAs(string $accounting, bool $selling): void {

		$eUser = new \user\User(['id' => 910601]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = new \structure\Member([
			'structure' => static::STRUCTURE,
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => $accounting,
				'accountingAnalyze' => FALSE,
				'selling' => $selling,
				'planning' => \structure\Role::FULL,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [$eUser['id'] => new \Collection([static::STRUCTURE => $eMember])] + $property->getValue());

	}

}
?>
