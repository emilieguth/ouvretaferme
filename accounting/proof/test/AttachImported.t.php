<?php
namespace proof;

/**
 * Un justificatif joint à une écriture reprise du FEC d'un cabinet (lot justificatif-ecriture-importee du
 * chantier pieces-justificatives), dans chaque régime :
 * - l'écriture reprise reçoit le justificatif depuis sa roue comme depuis la fiche, son exercice ouvert ou
 *   clos, et rien n'est écrit sur ses lignes : ni pièce, ni date de pièce, ni `updatedAt` ;
 * - le FEC exporté garde la PieceRef reprise, ou `OTF-<id>` à défaut, avant comme après ;
 * - une PieceRef reprise qui égale le numéro du justificatif reste au détachement, et justifie encore le groupe ;
 * - sur un exercice clos, le rattachement ne s'annule pas (R-23) ;
 * - un groupe qui porte un à-nouveau, repris ou saisi à la main, ne reçoit aucun justificatif et n'est pas
 *   proposé à la fiche ;
 * - une écriture saisie dans OTF garde son comportement : pièce recopiée en exercice ouvert, rien d'écrit
 *   en exercice clos (CL-49).
 *
 * Lancement : dev/test package=proof file=AttachImported
 */
class AttachImportedTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';

	const NUMBER = 'FA-2026-118';

	public function setUp(): void {
		parent::setUp();
		$this->setClock(self::DATE);
	}

	public function testEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->connectAuthor();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($accountingMode, $hasVat);

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->checkImportedOpen($regime);
			$this->checkImportedDocumentEqual($regime);
			$this->checkImportedWithoutDocument($regime);
			$this->checkOpening($regime);
			$this->checkWrittenOpen($regime);

			$this->setClosed(TRUE);

			$this->checkImportedClosed($regime);
			$this->checkWrittenClosed($regime);

			$this->setClosed(FALSE);

		});

	}

	/** Exercice ouvert, écriture reprise sans numéro : `acceptWrite()` la laisse modifier, le justificatif n'y écrit rien. */
	private function checkImportedOpen(string $regime): void {

		$hash = $this->createImported('Reprise ouverte', document: NULL);

		$this->assertTrue(OperationLib::isAttachable($hash), $regime.' : la reprise passe la règle de la fiche');
		$this->assertTrue($this->isAttachableFromOperation($hash), $regime.' : la roue de l\'écriture reprise offre le geste');
		$this->assertTrue($this->openAttachPanel($hash) instanceof \ViewAction, $regime.' : le panneau de l\'écriture s\'ouvre');

		$before = $this->getRows($hash);

		$eProof = $this->createProof();
		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), $regime.' : la reprise reçoit le justificatif');

		$this->assertEquals($before, $this->getRows($hash), $regime.' : aucune ligne reprise ne change, `updatedAt` compris');

	}

	/** La PieceRef reprise égale le numéro du justificatif : le détachement la laisse, et le groupe reste justifié. */
	private function checkImportedDocumentEqual(string $regime): void {

		$hash = $this->createImported('Reprise de même pièce', document: self::NUMBER);

		$pieceBefore = $this->getPieceRef($hash);
		$this->assertEquals(self::NUMBER, $pieceBefore, $regime.' : contrôle du décor, la PieceRef reprise');

		$eProof = $this->createProof();
		$this->assertTrue($this->attachOperation($eProof, $hash)->ok(), $regime.' : rattaché');

		$rows = $this->getRows($hash);
		$eProofOperation = OperationLib::getByHash($hash)->first();

		$this->assertTrue(WritingLib::getCopiedDocuments($eProof, [$hash])->empty(), $regime.' : la pièce reprise n\'est pas tenue pour recopiée');
		$this->assertTrue(OperationLib::remainsJustified($eProofOperation), $regime.' : détaché, le groupe reste justifié par sa pièce reprise');

		OperationLib::delete($eProofOperation);

		$this->assertEquals($rows, $this->getRows($hash), $regime.' : le détachement laisse la PieceRef reprise');
		$this->assertEquals($pieceBefore, $this->getPieceRef($hash), $regime.' : le FEC exporté garde la PieceRef');

	}

	/** Une reprise sans PieceRef : le FEC exporté ne prend pas le numéro du justificatif. */
	private function checkImportedWithoutDocument(string $regime): void {

		$hash = $this->createImported('Reprise sans pièce', document: NULL);

		$pieceBefore = $this->getPieceRef($hash);
		$this->assertTrue(str_starts_with($pieceBefore, 'OTF-'), $regime.' : contrôle du décor, une valeur conventionnelle');

		$this->assertTrue($this->attachOperation($this->createProof(), $hash)->ok(), $regime.' : rattaché');

		$this->assertEquals($pieceBefore, $this->getPieceRef($hash), $regime.' : le FEC exporté garde la valeur conventionnelle');

		// Le même groupe saisi dans OTF prend, lui, le numéro du justificatif (étage 3 de `getPieceRefs()`)
		$hashWritten = $this->createOperationGroup(19.0, 'Saisie sans pièce');
		$this->assertTrue($this->attachOperation($this->createProof(), $hashWritten)->ok(), $regime.' : saisie rattachée');
		$this->assertEquals(self::NUMBER, $this->getPieceRef($hashWritten), $regime.' : la saisie prend le numéro du justificatif');

	}

	/** Les à-nouveaux reportent un bilan : ni repris, ni saisis à la main, ils ne reçoivent de justificatif. */
	private function checkOpening(string $regime): void {

		$eProof = $this->createProof();

		$cases = [
			'à-nouveau repris' => $this->createImported('Ouverture reprise', document: NULL, isOpening: TRUE),
			'à-nouveau saisi à la main' => $this->setOpening($this->createOperationGroup(23.0, 'Ouverture saisie')),
		];

		foreach($cases as $case => $hash) {

			$this->assertFalse(OperationLib::isAttachable($hash), $regime.', '.$case.' : refusé par la règle de la fiche');
			$this->assertFalse($this->isAttachableFromOperation($hash), $regime.', '.$case.' : la roue n\'offre pas le geste');

			$fw = $this->attachOperation($eProof, $hash);
			$this->assertTrue($fw->has('Operation::hash.attachable'), $regime.', '.$case.' : le rattachement est refusé');

			$this->assertFalse(OperationLib::getCandidates($eProof, ProofLib::getSearch('Ouverture'))->offsetExists($hash), $regime.', '.$case.' : absent des candidats');

		}

	}

	/** Une saisie d'OTF en exercice ouvert reçoit le numéro du justificatif comme pièce, comme avant le lot. */
	private function checkWrittenOpen(string $regime): void {

		$hash = $this->createOperationGroup(17.0, 'Saisie ouverte');

		$this->assertTrue($this->attachOperation($this->createProof(), $hash)->ok(), $regime.' : rattaché');

		$this->assertEquals([self::NUMBER], array_values(array_unique(array_column($this->getRows($hash), 'document'))), $regime.' : la saisie reçoit le numéro en pièce');

	}

	/** Exercice clos : la reprise reçoit le justificatif, rien n'est écrit, et le rattachement reste. */
	private function checkImportedClosed(string $regime): void {

		$hash = $this->createImported('Reprise close', document: NULL);

		$this->assertTrue($this->isAttachableFromOperation($hash), $regime.', exercice clos : la roue offre le geste (CL-49)');

		$before = $this->getRows($hash);
		$pieceBefore = $this->getPieceRef($hash);

		$this->assertTrue($this->attachOperation($this->createProof(), $hash)->ok(), $regime.', exercice clos : la reprise reçoit le justificatif');

		$this->assertEquals($before, $this->getRows($hash), $regime.', exercice clos : rien n\'est écrit');
		$this->assertEquals($pieceBefore, $this->getPieceRef($hash), $regime.', exercice clos : le FEC exporté ne change pas');
		$this->assertFalse(OperationLib::getByHash($hash)->first()->acceptDelete(), $regime.', exercice clos : le rattachement ne s\'annule pas (R-23)');

	}

	private function checkWrittenClosed(string $regime): void {

		$hash = $this->createOperationGroup(21.0, 'Saisie close');

		$before = $this->getRows($hash);

		$this->assertTrue($this->attachOperation($this->createProof(), $hash)->ok(), $regime.', exercice clos : la saisie reçoit le justificatif');
		$this->assertEquals($before, $this->getRows($hash), $regime.', exercice clos : rien n\'est écrit sur la saisie');

	}

	/** Le justificatif du cas, numéroté comme une facture lue. */
	private function createProof(): Proof {

		$eProof = $this->depositOk();
		$eProof['number'] = self::NUMBER;

		ProofLib::update($eProof, ['number']); // Sans build() : le numéro qu'une lecture aurait posé, seul objet du cas.

		return $eProof;

	}

	/**
	 * Un groupe repris d'un FEC, comme `ImportLib` l'écrit : hash en `e`, pièce et date de pièce du fichier.
	 * Sans ImportLib : l'import lit un fichier entier et ses contrôles, qui ne sont pas l'objet du cas.
	 */
	private function createImported(string $description, ?string $document, bool $isOpening = FALSE): string {

		$hash = $this->createOperationGroup(31.0, $description, letter: \journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

		\journal\Operation::model()
			->whereHash($hash)
			->update([
				'document' => $document,
				'documentDate' => ($document === NULL) ? NULL : $this->getFinancialYear()['startDate'],
				'isOpening' => $isOpening,
				'updatedAt' => '2026-03-02 08:00:00',
			]);

		return $hash;

	}

	/** Toutes les lignes du groupe portent l'à-nouveau. Par le modèle, comme `createOperationGroup()`. */
	private function setOpening(string $hash): string {

		\journal\Operation::model()
			->whereHash($hash)
			->update(['isOpening' => TRUE]);

		return $hash;

	}

	/**
	 * Les lignes du groupe telles qu'en base, toutes colonnes, pour une comparaison avant et après : un élément
	 * délégué se compare par son identifiant, `assertEquals()` comparant à l'identique.
	 */
	private function getRows(string $hash): array {

		return \journal\Operation::model()
			->select(\journal\Operation::model()->getProperties())
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\journal\Operation $eOperation) => array_map(
				fn($value) => ($value instanceof \Element) ? ($value->notEmpty() ? $value['id'] : NULL) : $value,
				$eOperation->getArrayCopy()
			));

	}

	private function getPieceRef(string $hash): string {

		$cOperation = \journal\Operation::model()
			->select(['id', 'hash', 'amount', 'document'])
			->whereHash($hash)
			->getCollection();

		return \financialYear\FecLib::getPieceRefs($cOperation)[$hash];

	}

	/** Le drapeau que la liste et la fiche de l'écriture lisent pour offrir « Joindre un justificatif ». */
	private function isAttachableFromOperation(string $hash): bool {

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->getCollection();

		OperationLib::fillOperations($cOperation, onEveryLine: TRUE);

		return $cOperation->first()['isAttachable'];

	}

	private function openAttachPanel(string $hash): \Action {

		return $this->runPage('attachOperation', 'GET', ['hash' => $hash], 'proof/proof');

	}

	/** L'exercice du décor clos ou rouvert, pour la durée de la transaction, comme `OperationMissing.t.php`. */
	private function setClosed(bool $closed): void {

		// Sans FinancialYearLib : la clôture réelle passe par une dizaine de contrôles qui ne sont pas
		// l'objet du cas, seul compte l'état clos de l'exercice, annulé avec la transaction.
		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), [
			'status' => $closed ? \financialYear\FinancialYear::CLOSE : \financialYear\FinancialYear::OPEN,
			'closeDate' => $closed ? \Clock::date() : NULL,
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Le régime de l'exercice du décor, pour la durée de la transaction. Sans build() : l'écran de l'exercice refuserait
	 * de changer la tenue d'un exercice qui porte des écritures, et le décor passe d'un régime à l'autre.
	 */
	private function setRegime(string $accountingMode, bool $hasVat): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
		]);

		$eFinancialYear['accountingMode'] = $accountingMode;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->setStructureHasVat($hasVat);

	}

}
?>
