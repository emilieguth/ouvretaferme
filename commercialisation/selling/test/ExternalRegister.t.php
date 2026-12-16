<?php
namespace selling;

/**
 * Le registre des documents de vente (`ExternalRegisterLib`) : ce que chaque geste y écrit, ce que la
 * passe de nuit y rattrape, ce qu'une correction de la structure y marque, et ce que la fiche de
 * l'administration en relit.
 *
 * Le décor est celui d'`external` : la structure F1 et le ticket d'exemple, lu par une lecture simulée,
 * sans appel à un modèle de langue. Le registre vit en base commune, sur la connexion de la transaction du test,
 * qui l'annule avec le reste.
 *
 * Lancement : dev/test package=selling file=ExternalRegister
 */
class ExternalRegisterTest extends \external\ImportFixtureTest {

	/**
	 * Chaque doNN au-dessus de la garde de la passe qui change une table d'`external`, avec les colonnes
	 * qu'il ajoute. Une liste vide dit qu'il n'ajoute qu'une valeur d'enum, qu'une base en retard ne porte simplement pas.
	 */
	const MIGRATIONS_AFTER_SYNCHRONIZE = [
		'do353' => ['proof'],
	];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testTheDepositWritesAReadingLine(): void {

		$eDocument = new \external\Document(['customer' => $this->getCustomer()]);
		\external\DocumentLib::create($eDocument, new \Collection([\external\FileLib::build(base64_decode(self::PNG), 0)]));

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertTrue($eExternalRegister->notEmpty(), 'le dépôt écrit la ligne');
		$this->assertEquals(ExternalRegister::READING, $eExternalRegister['status'], 'en lecture');
		$this->assertEquals(NULL, $eExternalRegister['type'], 'sans type, que rien n\'a encore lu');
		$this->assertEquals(1, $eExternalRegister['files'], 'une photo');
		$this->assertEquals(ExternalRegister::PHOTO, $eExternalRegister['fileType']);
		$this->assertEquals(NULL, $eExternalRegister['readAt'], 'pas encore lu');
		$this->assertEquals(self::NOW, $eExternalRegister['statusAt'], 'le geste date son statut');
		$this->assertTrue($eExternalRegister['excluded'], 'le décor des tests est hors des chiffres');

	}

	public function testAReplacementWritesBothLines(): void {

		$eDocumentReplaced = $this->createDocument();

		$eDocument = new \external\Document(['customer' => $this->getCustomer()]);
		\external\DocumentLib::create($eDocument, new \Collection([\external\FileLib::build(base64_decode(self::PNG), 0)]), $this->getDocument($eDocumentReplaced));

		$this->assertEquals(ExternalRegister::ABANDONED, $this->getRegister($eDocumentReplaced)['status'], 'le ticket remplacé passe abandonné');
		$this->assertEquals(ExternalRegister::READING, $this->getRegister($eDocument)['status'], 'le nouveau dépôt est en lecture');

	}

	public function testTheReadingWritesItsValues(): void {

		$eDocument = $this->createDocument();
		$cLine = \external\LineLib::getByDocument($eDocument);

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertEquals(ExternalRegister::READ, $eExternalRegister['status'], 'à importer');
		$this->assertEquals(ExternalRegister::BALANCE, $eExternalRegister['type'], 'un ticket de balance');
		$this->assertEquals(3, $eExternalRegister['files'], 'trois photos');
		$this->assertEquals(self::NOW, $eExternalRegister['readAt'], 'lu à la date de la lecture');
		$this->assertEquals(1581.00, $eExternalRegister['readAmountIncludingVat'], 'le total lu');
		$this->assertEquals(82.40, $eExternalRegister['readVat'], 'la TVA lue');
		$this->assertEquals(1581.00, $eExternalRegister['readCash'], 'les espèces lues');
		$this->assertEquals(183, $eExternalRegister['readTickets'], 'les tickets lus');
		$this->assertEquals($cLine->count(), count($eExternalRegister['readLines']), 'une entrée par ligne lue');
		$this->assertEquals(0, $eExternalRegister['corrected']->get(), 'rien n\'est corrigé');

		foreach($eExternalRegister['readLines'] as $lineRead) {
			$keys = array_keys($lineRead);
			sort($keys);
			$this->assertEquals(['amount', 'fingerprint', 'number', 'quantity', 'unit'], $keys, 'jamais le libellé');
		}

	}

	public function testACorrectionIsMarked(): void {

		$eDocument = $this->createDocument();

		$eDocument['amountIncludingVat'] = 1500.00;
		\external\DocumentLib::update($eDocument, ['amountIncludingVat']);

		$eLine = \external\LineLib::getByDocument($eDocument)->find(fn(\external\Line $eLine) => $eLine['number'] === '14', limit: 1);
		$eLine['amountIncludingVat'] = 100.00;
		\external\LineLib::update($eLine, ['amountIncludingVat']);

		ExternalRegisterLib::synchronizeStructure($this->eStructure);

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertEquals(ExternalRegister::READ, $eExternalRegister['status'], 'toujours à importer');
		$this->assertTrue($eExternalRegister['corrected']->value(ExternalRegister::AMOUNT), 'le total corrigé');
		$this->assertTrue($eExternalRegister['corrected']->value(ExternalRegister::LINES), 'une ligne corrigée');
		$this->assertFalse($eExternalRegister['corrected']->value(ExternalRegister::VAT), 'pas la TVA');
		$this->assertEquals(1581.00, $eExternalRegister['readAmountIncludingVat'], 'la valeur lue reste celle de la lecture');
		$this->assertEquals(1500.00, $eExternalRegister['amountIncludingVat'], 'à côté de celle d\'aujourd\'hui');

		$rows = ExternalRegisterLib::getRows($eExternalRegister, \external\LineLib::getByDocument($eDocument));
		$rowsCorrected = array_values(array_filter($rows, fn(array $row) => $row['state'] === 'corrected'));

		$this->assertEquals(1, count($rowsCorrected), 'la fiche montre une ligne corrigée');
		$this->assertEquals('14', $rowsCorrected[0]['eLine']['number'], 'au même numéro');
		$this->assertEquals(104.03, $rowsCorrected[0]['read']['amount'], 'avec le montant lu');
		$this->assertEquals(count($rows), \external\LineLib::getByDocument($eDocument)->count(), 'ni ajoutée ni retirée');

	}

	public function testARemovedLineKeepsItsPlace(): void {

		$eDocument = $this->createDocument();

		$cLine = \external\LineLib::getByDocument($eDocument);
		$eLine = $cLine->find(fn(\external\Line $eLine) => $eLine['number'] === '26', limit: 1);

		\external\LineLib::delete($eLine);

		ExternalRegisterLib::synchronizeStructure($this->eStructure);

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertTrue($eExternalRegister['corrected']->value(ExternalRegister::LINES), 'une ligne retirée est une correction des lignes');

		$rows = ExternalRegisterLib::getRows($eExternalRegister, \external\LineLib::getByDocument($eDocument));
		$rowsRemoved = array_values(array_filter($rows, fn(array $row) => $row['state'] === 'removed'));

		$this->assertEquals(1, count($rowsRemoved), 'la ligne retirée reste dans la fiche');
		$this->assertEquals('26', $rowsRemoved[0]['read']['number'], 'avec son numéro');
		$this->assertTrue($rowsRemoved[0]['eLine']->empty(), 'sans ligne actuelle');
		$this->assertEquals($cLine->count(), count($rows), 'à sa place parmi les autres');

	}

	public function testTheImportWritesTheSale(): void {

		$eDocument = $this->createDocument();

		$eSale = \external\ImportLib::import($eDocument, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertEquals(ExternalRegister::IMPORTED, $eExternalRegister['status'], 'l\'import écrit la ligne');
		$this->assertEquals($eSale['id'], $eExternalRegister['sale']['id'], 'avec sa vente');
		$this->assertEquals(\external\LineLib::getByDocument($eDocument)->count(), $eExternalRegister['linesFree'], 'chaque ligne importée sans produit');
		$this->assertEquals(0, $eExternalRegister['linesProduct']);
		$this->assertEquals(0, $eExternalRegister['corrected']->get(), 'un import sans correction');

		$eSaleSheet = ExternalRegisterLib::getSale($eExternalRegister);

		$this->assertEquals(1581.00, $eSaleSheet['priceIncludingVat'], 'la fiche lit la vente');
		$this->assertEquals(1, $eSaleSheet['cPayment']->count(), 'son règlement');
		$this->assertTrue($eSaleSheet['cSaleCredit']->empty(), 'et aucun avoir');

	}

	public function testADeletedSaleIsSeenByThePass(): void {

		$eDocument = $this->createDocument();

		$eSale = \external\ImportLib::import($eDocument, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));

		// Sans SaleLib::delete(), qui refuse une vente livrée : le test pose l'état qu'une suppression laisse,
		// la vente partie de la base commune pendant que le document la cite encore
		Sale::model()->delete($eSale);

		ExternalRegisterLib::synchronizeStructure($this->eStructure);

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertEquals(ExternalRegister::SALE_DELETED, $eExternalRegister['status'], 'vente supprimée (CL-109)');
		$this->assertEquals($eSale['id'], $eExternalRegister['sale']['id'], 'la ligne garde la vente citée');

	}

	public function testACreditNoteIsSeenByThePass(): void {

		$eDocument = $this->createDocument();

		$eSale = \external\ImportLib::import($eDocument, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));

		$eDocumentOther = $this->createDocument(header: ['rapport' => '20261003002'] + self::HEADER);
		$eSaleCredit = \external\ImportLib::import($eDocumentOther, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1581.00]));

		// Sans SaleLib::creditNote(), qui demanderait les articles de l'avoir : le test pose la seule chose
		// que le registre lit d'un avoir, une vente négative qui cite celle qu'elle corrige
		Sale::model()->update($eSaleCredit, ['duplicateOf' => $eSale['id'], 'priceIncludingVat' => -1581.00]);

		ExternalRegisterLib::synchronizeStructure($this->eStructure);

		$this->assertEquals(ExternalRegister::CREDITED, $this->getRegister($eDocument)['status'], 'corrigé par un avoir (CL-110)');
		$this->assertEquals(ExternalRegister::IMPORTED, $this->getRegister($eDocumentOther)['status'], 'l\'avoir n\'est pas lui-même corrigé');

	}

	public function testAMissingLineIsWrittenByThePass(): void {

		$eDocument = $this->createDocument();

		ExternalRegisterLib::synchronizeStructure($this->eStructure);

		$eExternalRegister = $this->getRegister($eDocument);

		// Sans ExternalRegisterLib : le test pose l'état qu'un geste laisse quand son écriture au registre
		// échoue après la transaction, une ligne absente
		ExternalRegister::model()->delete($eExternalRegister);

		$this->setClock('2026-10-06 00:00:00');

		ExternalRegisterLib::synchronizeStructure($this->eStructure);

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertTrue($eExternalRegister->notEmpty(), 'la passe rattrape la ligne (CL-111)');
		$this->assertEquals(ExternalRegister::READ, $eExternalRegister['status'], 'au statut du document');
		$this->assertEquals($eExternalRegister['depositedAt'], $eExternalRegister['statusAt'], 'à une date de statut que la passe ne connaît pas');
		$this->assertEquals(NULL, $eExternalRegister['readAt'], 'sans les valeurs lues, qu\'elle n\'a pas vues');

	}

	public function testAStatusChangedBetweenTwoPassesIsDated(): void {

		$eDocument = $this->createDocument();

		$this->setClock('2026-10-05 11:00:00');

		// Sans DocumentLib::abandon(), qui écrirait lui-même au registre : le test laisse le changement à la
		// passe, comme quand l'écriture du geste a échoué
		\external\Document::model()->update($eDocument, ['status' => \external\Document::ABANDONED]);

		ExternalRegisterLib::synchronizeStructure($this->eStructure);

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertEquals(ExternalRegister::ABANDONED, $eExternalRegister['status'], 'abandonné entre deux passes');
		$this->assertEquals('2026-10-05 11:00:00', $eExternalRegister['statusAt'], 'daté par la passe qui le voit');

	}

	public function testADocumentGoneFromItsBaseIsDeleted(): void {

		$eDocument = $this->createDocument();

		// Le ménage efface un document par lots de structures ; le test retire la ligne sans lui, ce qui
		// est l'état que la passe constate après le ménage
		\external\LineLib::deleteByDocument($eDocument);
		\external\File::model()->whereDocument($eDocument)->delete();
		\external\Document::model()->delete($eDocument);

		$this->setClock('2026-10-06 00:00:00');

		ExternalRegisterLib::synchronizeStructure($this->eStructure);

		$eExternalRegister = $this->getRegister($eDocument);

		$this->assertEquals(ExternalRegister::DELETED, $eExternalRegister['status'], 'la ligne passe effacée');
		$this->assertEquals('2026-10-06 00:00:00', $eExternalRegister['deletedAt'], 'datée de la passe');
		$this->assertEquals(0, $eExternalRegister['files'], 'sans fichiers');
		$this->assertTrue(ExternalRegisterLib::getDocument($eExternalRegister)->empty(), 'la fiche n\'a plus de document à lire (CL-112)');

	}

	public function testTheSameDocumentIdInTwoStructures(): void {

		$eDocument = $this->createDocument();

		// Sans ExternalRegisterLib, qui n'écrit que la structure qu'il a ouverte : le test pose la ligne d'une
		// autre base qui porte le même identifiant de document
		$eExternalRegisterOther = new ExternalRegister([
			'structure' => new \structure\Structure(['id' => \structure\FixtureLib::F2]),
			'document' => $eDocument['id'],
			'files' => 1,
			'fileType' => ExternalRegister::PHOTO,
			'depositedAt' => self::NOW,
			'status' => ExternalRegister::READING,
			'statusAt' => self::NOW,
		]);

		\structure\StructureLib::keepConnection(function() use($eExternalRegisterOther) {
			\structure\StructureLib::connectDatabase($eExternalRegisterOther['structure'], migrate: FALSE);
			ExternalRegister::model()->insert($eExternalRegisterOther);
		});

		ExternalRegisterLib::synchronizeStructure($this->eStructure);

		$this->assertEquals(ExternalRegister::READ, $this->getRegister($eDocument)['status'], 'la ligne du décor suit son document');
		$this->assertEquals(ExternalRegister::READING, ExternalRegister::model()->select('status')->whereId($eExternalRegisterOther['id'])->get()['status'], 'celle de l\'autre structure n\'est pas touchée (CL-106)');

	}

	public function testAReducedReportIsNotACorrection(): void {

		$eDocumentReceipt = $this->readDocument([
			'type' => 'caisse',
			'numero' => '000514',
			'date_document' => '2026-10-03',
			'balance' => '1',
			'rapport' => '20261003001',
			'total' => 10.55,
			'tva' => 0.55,
			'especes' => 10.55,
			'hors_especes' => 0.00,
		], [
			['numero' => '14', 'libelle' => 'Carotte Conservation', 'quantite' => 2.500, 'unite' => 'kg', 'pieces' => NULL, 'passages' => NULL, 'montant' => 10.55, 'montant_ht' => NULL, 'tva' => 0.55, 'taux' => NULL, 'conditionnement' => NULL, 'contenu' => NULL, 'photo' => 1],
		]);

		foreach(\external\LineLib::getByDocument($eDocumentReceipt) as $eLine) {
			$eLine['free'] = TRUE;
			\external\LineLib::update($eLine, ['free']);
		}

		\external\ImportLib::import($eDocumentReceipt, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 10.55]));

		$eDocumentReport = $this->createDocument(header: ['date_document' => '2026-10-03'] + self::HEADER);

		$eSale = \external\ImportLib::import($eDocumentReport, ['deliveredAt' => '2026-10-03'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 1570.45]));

		$eExternalRegister = $this->getRegister($eDocumentReport);

		$this->assertEquals(1570.45, SaleLib::getById($eSale['id'])['priceIncludingVat'], 'la vente porte le total diminué du ticket');
		$this->assertEquals(1581.00, $eExternalRegister['amountIncludingVat'], 'le registre garde le total imprimé');
		$this->assertEquals(0, $eExternalRegister['corrected']->get(), 'ce n\'est pas une correction (CL-113)');

		$eDocumentSheet = ExternalRegisterLib::getDocument($eExternalRegister);

		$this->assertEquals([$eDocumentReceipt['id']], $eDocumentSheet['cDocumentDeducted']->getIds(), 'la fiche montre le ticket déjà importé');

	}

	public function testABaseThatCannotBeReadIsNotOpened(): void {

		$bases = \external\DocumentLib::getBases();

		$eStructure = \structure\Structure::model()
			->select(['id', 'version'])
			->whereId($this->eStructure['id'])
			->get();

		$this->assertTrue(ExternalRegisterLib::connect($eStructure, $bases), 'la base du décor se lit');
		$this->assertFalse(ExternalRegisterLib::connect($eStructure, []), 'une base absente ne s\'ouvre pas');

		$eStructureLate = new \structure\Structure([
			'id' => $eStructure['id'],
			'version' => ExternalRegisterLib::MIGRATION * 10 - 1,
		]);

		$this->assertFalse(ExternalRegisterLib::connect($eStructureLate, $bases), 'une base en retard sur ce que lit la fiche ne se migre pas pour être lue (CL-112)');

		// La passe lit une base en retard sur la fiche tant qu'elle tient ses colonnes à elle, qui peuvent dater
		// du même doNN que celles de la fiche (do325, la feuille AmapJ) : le retard se mesure donc sur son niveau
		$eStructureLate['version'] = ExternalRegisterLib::MIGRATION_SYNCHRONIZE * 10;
		$this->assertTrue(ExternalRegisterLib::connect($eStructureLate, $bases, ExternalRegisterLib::MIGRATION_SYNCHRONIZE), 'la passe lit une base à son niveau');

		$eStructureLate['version'] = ExternalRegisterLib::MIGRATION_SYNCHRONIZE * 10 - 1;
		$this->assertFalse(ExternalRegisterLib::connect($eStructureLate, $bases, ExternalRegisterLib::MIGRATION_SYNCHRONIZE), 'ni la passe une base en retard sur ses colonnes');

		// La structure du décor elle-même : l'ouverture la pose comme connectée pour la suite du test
		$this->assertTrue(ExternalRegisterLib::connect($eStructure, $bases));

	}

	public function testTheScreenCountsTheVisibleLines(): void {

		$search = new \Search();

		$countsBefore = ExternalRegisterLib::countForAdmin($search);

		$eDocument = $this->createDocument();

		$this->assertEquals($countsBefore, ExternalRegisterLib::countForAdmin($search), 'une ligne du décor ne compte pas');

		// Le décor est exclu par construction : le test rend sa ligne visible pour éprouver les nombres de
		// l'écran, ce qu'aucun geste du produit ne fait
		ExternalRegister::model()->update($this->getRegister($eDocument), ['excluded' => FALSE]);

		$counts = ExternalRegisterLib::countForAdmin($search);

		$this->assertEquals($countsBefore['total'] + 1, $counts['total'], 'la ligne compte');
		$this->assertEquals($countsBefore['statuses'][ExternalRegister::READ] + 1, $counts['statuses'][ExternalRegister::READ], 'à importer');
		$this->assertEquals($countsBefore['types'][ExternalRegister::BALANCE] + 1, $counts['types'][ExternalRegister::BALANCE], 'un ticket de balance');

		$searchStructure = new \Search(['id' => $this->eStructure['id']]);

		$this->assertEquals(1, ExternalRegisterLib::countForAdmin($searchStructure)['total'], 'la recherche par structure la trouve seule');
		$this->assertEquals(1, ExternalRegisterLib::getForAdmin($searchStructure, 0)->count(), 'dans la liste');

	}

	public function testNoLaterMigrationChangesWhatTheRegisterReads(): void {

		$modules = [\external\Document::class, \external\Line::class, \external\File::class];

		$checked = 0;

		foreach(new \ReflectionClass(\data\MigrateLib::class)->getMethods() as $method) {

			if(
				preg_match('/^do([0-9]+)$/', $method->getName(), $match) === 0 or
				(int)$match[1] <= ExternalRegisterLib::MIGRATION
			) {
				continue;
			}

			$lines = file($method->getFileName());
			$source = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

			foreach($modules as $module) {

				$table = $module::model()->getTable();

				$changes = (
					str_contains($source, "ModuleAdministration('".$module."')") or
					(str_contains($source, "'".$table."'") and str_contains($source, 'ALTER TABLE'))
				);

				$this->assertFalse($changes, $method->getName().' change `'.$table.'` : monter ExternalRegisterLib::MIGRATION jusqu\'à lui');

			}

			$checked++;

		}

		// Les doNN jusqu'au plancher ont quitté MigrateLib, une garde plus basse ne lit que ceux qui restent
		$this->assertEquals(\data\MigrateLib::VERSION - max(ExternalRegisterLib::MIGRATION, \data\MigrateLib::FLOOR), $checked, 'chaque doNN au-dessus de la garde est lu');

	}

	public function testNoLaterMigrationAddsWhatThePassReads(): void {

		$modules = [\external\Document::class, \external\Line::class, \external\File::class];

		$found = [];

		foreach(new \ReflectionClass(\data\MigrateLib::class)->getMethods() as $method) {

			if(
				preg_match('/^do([0-9]+)$/', $method->getName(), $match) === 0 or
				(int)$match[1] <= ExternalRegisterLib::MIGRATION_SYNCHRONIZE
			) {
				continue;
			}

			$lines = file($method->getFileName());
			$source = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

			foreach($modules as $module) {

				$table = $module::model()->getTable();

				if(
					str_contains($source, "ModuleAdministration('".$module."')") or
					(str_contains($source, "'".$table."'") and str_contains($source, 'ALTER TABLE'))
				) {
					$found[] = $method->getName();
					break;
				}

			}

		}

		sort($found);

		$this->assertEquals(array_keys(self::MIGRATIONS_AFTER_SYNCHRONIZE), $found, 'un doNN change une table d\'external : le déclarer avec les colonnes qu\'il ajoute');

		$columnsRead = array_merge(ExternalRegisterLib::SYNCHRONIZE_DOCUMENT, ExternalRegisterLib::SYNCHRONIZE_LINE, ['document', 'type']);

		foreach(self::MIGRATIONS_AFTER_SYNCHRONIZE as $migration => $columns) {
			$this->assertEquals([], array_values(array_intersect($columns, $columnsRead)), $migration.' ajoute une colonne que lit la passe : monter ExternalRegisterLib::MIGRATION_SYNCHRONIZE jusqu\'à lui');
		}

	}

	public function testADeletedLineIsPurgedAfterTwelveMonths(): void {

		$eDocument = $this->createDocument();

		$eExternalRegisterOld = $this->getRegister($eDocument);

		// Sans ExternalRegisterLib::write(), qui date toujours de maintenant : le test pose l'état qu'une
		// passe d'il y a un an aurait laissé
		ExternalRegister::model()->update($eExternalRegisterOld, ['status' => ExternalRegister::DELETED, 'deletedAt' => '2025-10-04 10:00:00']);

		$eDocumentRecent = $this->createDocument(header: ['rapport' => '20261003002'] + self::HEADER);

		$eExternalRegisterRecent = $this->getRegister($eDocumentRecent);

		ExternalRegister::model()->update($eExternalRegisterRecent, ['status' => ExternalRegister::DELETED, 'deletedAt' => '2025-10-06 10:00:00']);

		new \ReflectionMethod(ExternalRegisterLib::class, 'purge')->invoke(NULL);

		$this->assertFalse(ExternalRegister::model()->whereId($eExternalRegisterOld['id'])->exists(), 'effacé depuis douze mois et un jour, il s\'en va');
		$this->assertTrue(ExternalRegister::model()->whereId($eExternalRegisterRecent['id'])->exists(), 'depuis douze mois moins un jour, il reste');

	}

	private function getRegister(\external\Document $eDocument): ExternalRegister {

		return ExternalRegister::model()
			->select(ExternalRegister::getSelection())
			->whereStructure($this->eStructure)
			->whereDocument($eDocument['id'])
			->get();

	}

}
?>
