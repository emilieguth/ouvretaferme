<?php
namespace external;

/**
 * Le ménage des documents déposés depuis plus d'un an (R-04, lot ménage) : un document qui n'a pas été
 * importé disparaît avec ses lignes et ses fichiers, un document importé garde sa ligne et perd ses
 * fichiers, sauf une facture (R-56). Les médias partent ensuite, quand plus aucune ligne ne les cite.
 *
 * L'horloge est figée en tête de chaque méthode, `NOW()` compris (`Clock::set()` pose le `timestamp`
 * de chaque connexion) : les documents et les médias de la méthode sont datés de `NOW`, et le parc de
 * dev, déposé après, n'a jamais plus d'un an sous cette horloge. Seul `testCleanStructure()` l'avance,
 * sur la base de la structure de test et dans sa transaction.
 *
 * Lancement : dev/test package=external file=File
 */
class FileTest extends ImportFixtureTest {

	public function testCleanStructure(): void {

		$this->setClock(self::NOW);

		$eDocumentRead = $this->createDocument();

		$eDocumentAbandoned = $this->createDocument();
		DocumentLib::abandon($eDocumentAbandoned);

		// Sans ReadLib : un refus se pose à la lecture, et le ménage ne lit que le statut et le type
		$eDocumentRefused = $this->createDocument();
		$eDocumentRefused->merge([
			'status' => Document::REFUSED,
			'refusal' => Document::QUOTE,
		]);
		DocumentLib::update($eDocumentRefused, ['status', 'refusal']);

		$eDocumentFailed = $this->createDocument();
		$eDocumentFailed['status'] = Document::FAILED;
		DocumentLib::update($eDocumentFailed, ['status']);

		$eDocumentImported = $this->createDocument();
		ImportLib::import($eDocumentImported, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));

		$eDocumentInvoice = $this->createTyped(Document::INVOICE, 'F-2026-31', '2026-10-01');
		ImportLib::import($eDocumentInvoice, ['deliveredAt' => '2026-10-03', 'paid' => '1'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));

		$linesImported = LineLib::getByDocument($eDocumentImported)->count();
		$hashesRead = FileLib::getByDocument($eDocumentRead)->getColumn('hash');

		$base = \structure\StructureSetting::getDatabaseName(\structure\Structure::getConnected());

		$this->setClock(date('Y-m-d H:i:s', strtotime(self::NOW.' +1 year -1 day')));

		DocumentLib::cleanStructure($this->eStructure);

		$this->assertTrue($this->exists($eDocumentRead), 'un an moins un jour après le dépôt, rien ne bouge (M-1)');
		$this->assertEquals(3, FileLib::getByDocument($eDocumentImported)->count(), 'les fichiers d\'un document importé restent un an');

		$this->setClock(date('Y-m-d H:i:s', strtotime(self::NOW.' +1 year +1 day')));

		$count = DocumentLib::countCleanByBase($base, DocumentLib::getCleanThreshold());

		$this->assertTrue($count >= 5, 'les cinq documents de la méthode qui ont à effacer sont comptés, la facture importée n\'en a pas');
		$this->assertEquals($count, DocumentLib::cleanStructure($this->eStructure), 'le compte en SQL brut de `clean()` et la sélection de `cleanStructure()` disent la même chose');

		foreach([$eDocumentRead, $eDocumentAbandoned, $eDocumentRefused, $eDocumentFailed] as $eDocument) {
			$this->assertFalse($this->exists($eDocument), 'un document qui n\'a pas été importé disparaît (M-2) : '.$eDocument['status']);
			$this->assertEquals(0, LineLib::getByDocument($eDocument)->count(), 'avec ses lignes : '.$eDocument['status']);
			$this->assertEquals(0, FileLib::getByDocument($eDocument)->count(), 'et ses fichiers : '.$eDocument['status']);
		}

		$eDocumentImported = $this->getDocument($eDocumentImported);

		$this->assertEquals(Document::IMPORTED, $eDocumentImported['status'], 'un document importé reste, avec son identification (M-3, R-12)');
		$this->assertEquals($linesImported, LineLib::getByDocument($eDocumentImported)->count(), 'ses lignes restent');
		$this->assertEquals(0, FileLib::getByDocument($eDocumentImported)->count(), 'ses fichiers partent');
		$this->assertEquals(3, FileLib::getByDocument($eDocumentInvoice)->count(), 'les fichiers d\'une facture importée restent avec la vente (M-4, R-56)');

		$this->assertEquals(
			count($hashesRead),
			\media\Media::model()
				->whereType('external-file')
				->whereHash('IN', $hashesRead)
				->whereStatus(\media\Media::ACTIVE)
				->count(),
			'le ménage d\'une structure n\'efface que des lignes, les médias attendent `cleanMedia()`'
		);

		$this->assertEquals(0, DocumentLib::cleanStructure($this->eStructure), 'un second passage ne trouve rien (CL-95)');
		$this->assertEquals(0, DocumentLib::countCleanByBase($base, DocumentLib::getCleanThreshold()), 'le compte de `clean()` ne revient pas sur un document importé qui n\'a plus de fichier');

	}

	/**
	 * Le balayage lit toutes les bases de dev : il ne se lance jamais sous une horloge avancée, qui
	 * ferait partir pour de bon le fichier d'un média que le retour arrière rendrait en base. Les
	 * médias de la méthode sont vieillis à la place.
	 */
	public function testCleanMedia(): void {

		$this->setClock(self::NOW);

		$threshold = DocumentLib::getCleanThreshold();
		$libMedia = new \media\ExternalFileLib();

		if($this->assertDecorPresent($libMedia->getHashesActiveBefore($threshold) === [], 'aucun média de la dev n\'a plus d\'un an, sans quoi le balayage effacerait son fichier') === FALSE) {
			return;
		}

		$eDocumentOrphan = $this->createDocument(files: 1);
		$eDocumentCited = $this->createDocument(files: 1);
		$eDocumentYoung = $this->createDocument(files: 1);

		$hashOrphan = FileLib::getByDocument($eDocumentOrphan)->first()['hash'];
		$hashCited = FileLib::getByDocument($eDocumentCited)->first()['hash'];
		$hashYoung = FileLib::getByDocument($eDocumentYoung)->first()['hash'];

		FileLib::deleteByDocument($eDocumentOrphan);
		FileLib::deleteByDocument($eDocumentYoung);

		// Un média a plus d'un an d'envoi, ce qu'aucun chemin du produit ne fabrique : `updatedAt` s'écrit
		// en direct, la dispense des tests jouant parce que `build()` ne valide aucun média
		\media\Media::model()
			->whereType('external-file')
			->whereHash('IN', [$hashOrphan, $hashCited])
			->update([
				'updatedAt' => '2020-01-01 00:00:00'
			]);

		$this->assertEquals(1, FileLib::cleanMedia(), 'seul l\'orphelin vieilli part (M-6)');

		\media\ExternalFileLib::deleteFilesPending();

		$this->assertEquals(\media\Media::DELETED, $this->getStatus($hashOrphan));
		$this->assertFalse($this->isStored($hashOrphan), 'son fichier quitte le disque (M-5)');

		$this->assertEquals(\media\Media::ACTIVE, $this->getStatus($hashCited), 'un média vieilli encore cité reste (CL-94)');
		$this->assertTrue($this->isStored($hashCited), 'son fichier aussi');

		$this->assertEquals(\media\Media::ACTIVE, $this->getStatus($hashYoung), 'un orphelin de moins d\'un an reste');
		$this->assertTrue($this->isStored($hashYoung));

		$this->assertEquals(0, FileLib::cleanMedia(), 'un second passage ne trouve rien');

	}

	/**
	 * Sous l'horloge figée, le parc de dev n'a aucun document ni média de plus d'un an : `clean()` rend
	 * zéro sans ouvrir de base. Le zéro de la production du 07/10/2026 se lit pareil, les plus anciens
	 * dépôts datant d'octobre 2026 (CL-90).
	 */
	public function testCleanNothingToday(): void {

		$this->setClock(self::NOW);

		$this->assertEquals(0, DocumentLib::clean(), 'aucun document de plus d\'un an, rien ne part');

	}

	/**
	 * Un fichier ne se montre qu'avec un document qui le montre, sur chaque statut et chaque type.
	 */
	public function testAcceptFiles(): void {

		$this->setClock(self::NOW);

		foreach(Document::model()->getPropertyEnum('status') as $status) {

			foreach(Document::model()->getPropertyEnum('type') as $type) {

				// Sans ReadLib ni ImportLib : la règle ne lit que le statut, sur chaque type
				$eDocument = $this->createDocument(files: 1);
				$eDocument->merge([
					'status' => $status,
					'type' => $type,
				]);
				DocumentLib::update($eDocument, ['status', 'type']);

				$eDocument = $this->getDocument($eDocument);

				$expected = match($status) {
					Document::ABANDONED => FALSE,
					Document::READING, Document::UNREADABLE, Document::FAILED, Document::READ, Document::REFUSED, Document::IMPORTED => TRUE,
				};

				$this->assertEquals($expected, $eDocument->acceptFiles(), $status.' × '.$type);
				$this->assertEquals($eDocument->acceptFiles(), new File(['document' => $eDocument])->acceptContent(), 'un fichier se montre avec son document : '.$status.' × '.$type);

			}

		}

	}

	private function exists(Document $eDocument): bool {

		return Document::model()
			->whereId($eDocument['id'])
			->exists();

	}

	private function getStatus(string $hash): string {

		return \media\Media::model()
			->select('status')
			->whereType('external-file')
			->whereHash($hash)
			->get()['status'];

	}

	private function isStored(string $hash): bool {

		return is_file(\storage\DriverLib::directory().'/'.new \media\ExternalFileUi()->getBasenameByHash($hash));

	}

}
?>
