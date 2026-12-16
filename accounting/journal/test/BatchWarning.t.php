<?php
namespace journal;

/**
 * L'avertissement du panneau de modification en masse.
 *
 * La sélection se fait sur une ligne par groupe, la modification porte sur le groupe entier : c'est
 * ce que l'avertissement dit. Il n'existait que pour le libellé, alors que le tiers, la pièce
 * comptable et le journal s'appliquent de la même façon à toutes les écritures du groupe.
 *
 * Le cas d'une écriture seule ne se teste pas à l'écran sur la structure de référence : aucun de ses
 * groupes ne compte une seule écriture, une pièce comptable allant par paire au minimum. Il en existe
 * pourtant 578 sur le parc, mesuré le 2026-08-23 — des groupes déséquilibrés, souvent issus d'imports.
 * D'où ce test, qui appelle l'UI directement.
 *
 * Lancement : dev/test package=journal file=BatchWarning
 */
class BatchWarningTest extends \account\AccountingTest {

	/** Les quatre propriétés que la barre d'actions propose (JournalUi::getBatch()). */
	private const PROPERTIES = ['journalCode', 'document', 'thirdParty', 'description'];

	/** Chaque propriété avertit. */
	public function testEveryPropertyWarnsAboutTheWholeGroup(): void {

		foreach(self::PROPERTIES as $property) {

			$panel = $this->render($property, 3);

			$this->assertEquals(TRUE, str_contains($panel, 'util-block-warning'), $property.' : le bloc d\'avertissement est présent');

		}

	}

	/**
	 * Une écriture seule n'a rien à écraser : l'avertissement n'aurait rien à dire, et le laisser
	 * apparaître apprendrait à l'utilisateur à ne plus le lire.
	 */
	public function testASingleOperationDoesNotWarn(): void {

		foreach(self::PROPERTIES as $property) {

			$panel = $this->render($property, 1);

			$this->assertEquals(FALSE, str_contains($panel, 'util-block-warning'), $property.' : pas d\'avertissement sur une écriture seule');

		}

	}

	/**
	 * Le témoin du test précédent : sans lui, un rendu vide ou cassé passerait pour une absence
	 * d'avertissement. Le panneau doit bien avoir été produit.
	 */
	public function testTheSingleOperationPanelIsStillRendered(): void {

		$panel = $this->render('thirdParty', 1);

		$this->assertDiffer('', $panel, 'le panneau est rendu');

	}

	/**
	 * Rend le panneau pour une propriété et un nombre d'écritures donnés.
	 *
	 * Les écritures sont posées par le test : le nombre est ce qui décide de l'avertissement, et le
	 * chercher dans les données de la structure le rendrait dépendant de ce que les essais manuels y
	 * laissent.
	 */
	private function render(string $property, int $count): string {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		$hash = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);
		$eAccount = \account\AccountLib::askByClass('601', $eFinancialYear);

		if($eAccount->empty()) {
			throw new \Exception('Compte 601 absent du plan de la structure de référence #'.static::STRUCTURE);
		}

		for($index = 0; $index < $count; $index++) {

			OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad($eAccount['class']),
				'date' => $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'TEST avertissement '.$index,
				'amount' => 100.00,
				'type' => $index === 0 ? Operation::DEBIT : Operation::CREDIT,
				'vatRate' => 0,
			]);

		}

		$cOperation = OperationLib::getByHash($hash);

		$this->assertEquals($count, $cOperation->count(), 'le groupe posé compte '.$count.' écriture(s)');

		$properties = Operation::validateBatchProperties([$property]);

		// AccountingTest ne charge la structure qu'avec son id et sa version, alors que le panneau lit
		// son exercice pour afficher le récapitulatif : il est posé ici, comme StructureLib::load() le
		// ferait dans une vraie requête.
		$eStructure = new \structure\Structure($this->eStructure->getArrayCopy());
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$panel = new OperationWriteUi()->updatePropertyCollection(
			$eStructure,
			$properties,
			$cOperation,
			JournalCodeLib::deferred(),
			OperationLib::getCommonValues($cOperation, $properties)
		);

		return $panel->body;

	}

}
?>
