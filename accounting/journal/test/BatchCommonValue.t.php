<?php
namespace journal;

/**
 * Le pré-remplissage du panneau de modification en masse.
 *
 * Le panneau propose la valeur que toutes les écritures de la sélection partagent déjà, faute de
 * quoi enregistrer une seule propriété effacerait les autres. La valeur commune se cherchait par
 * `Collection::getColumn()`, qui écarte les NULL (`isset()` dans `getRecursiveColumn()`) : un groupe
 * sans pièce comptable rendait un tableau vide, dont `first()` tire FALSE, et `FormUi::getInputValue()`
 * écrit `0` pour un booléen. Le champ s'ouvrait donc pré-rempli à 0 sur toutes les écritures qui
 * n'ont pas de pièce, c'est-à-dire précisément celles qu'on ouvre le panneau pour renseigner.
 *
 * Le même écart faisait passer pour commune la pièce d'une seule écriture d'un groupe qui en compte
 * deux, l'écriture sans pièce n'étant pas comptée dans la comparaison.
 *
 * Lancement : dev/test package=journal file=BatchCommonValue
 */
class BatchCommonValueTest extends \account\AccountingTest {

	/** Aucune écriture ne porte de pièce : rien à proposer, et surtout pas un 0. */
	public function testAnEmptyPropertyProposesNothing(): void {

		$cOperation = $this->createGroup([NULL, NULL]);

		$eOperationCommon = OperationLib::getCommonValues($cOperation, ['document', 'documentDate']);

		$this->assertEquals(NULL, $eOperationCommon['document'], 'aucune pièce commune');
		$this->assertEquals(NULL, $eOperationCommon['documentDate'], 'aucune date de pièce commune');

	}

	/** Le rendu, où le défaut se voyait : un champ texte ouvert sur la valeur 0. */
	public function testAnEmptyPropertyRendersAnEmptyField(): void {

		$cOperation = $this->createGroup([NULL, NULL]);

		$panel = $this->render($cOperation, ['document', 'documentDate']);

		$input = $this->getInput($panel, 'document');

		$this->assertEquals(TRUE, $input !== NULL, 'le champ est bien rendu');
		$this->assertEquals(FALSE, str_contains((string)$input, 'value="0"'), 'et il est vide, pas à 0');

	}

	/** Toutes portent la même pièce : la proposer, sinon enregistrer le tiers l'effacerait. */
	public function testASharedValueIsProposed(): void {

		$cOperation = $this->createGroup(['AC-2026-001', 'AC-2026-001']);

		$eOperationCommon = OperationLib::getCommonValues($cOperation, ['document']);

		$this->assertEquals('AC-2026-001', $eOperationCommon['document'], 'la pièce partagée est proposée');

	}

	/**
	 * Une écriture seule porte la pièce du groupe : elle n'est pas commune. La proposer imposerait
	 * à l'autre écriture une valeur que l'utilisateur n'a pas saisie.
	 */
	public function testAValueMissingOnOneOperationIsNotCommon(): void {

		$cOperation = $this->createGroup(['AC-2026-002', NULL]);

		$eOperationCommon = OperationLib::getCommonValues($cOperation, ['document']);

		$this->assertEquals(NULL, $eOperationCommon['document'], 'une pièce absente ailleurs ne fait pas une valeur commune');

	}

	/** Le témoin : deux pièces différentes ne font pas une valeur commune non plus. */
	public function testTwoDifferentValuesAreNotCommon(): void {

		$cOperation = $this->createGroup(['AC-2026-003', 'AC-2026-004']);

		$eOperationCommon = OperationLib::getCommonValues($cOperation, ['document']);

		$this->assertEquals(NULL, $eOperationCommon['document'], 'deux pièces différentes ne font pas une valeur commune');

	}

	/**
	 * Un groupe d'écritures portant les pièces comptables données, une par écriture.
	 *
	 * Les écritures sont posées par le test : ce sont les valeurs comparées qui décident du
	 * pré-remplissage, et les chercher dans les données de la structure le rendrait dépendant de ce
	 * que les essais manuels y laissent.
	 */
	private function createGroup(array $documents): \Collection {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		$hash = OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE);
		$eAccount = \account\AccountLib::askByClass('601', $eFinancialYear);

		if($eAccount->empty()) {
			throw new \Exception('Compte 601 absent du plan de la structure de référence #'.static::STRUCTURE);
		}

		foreach($documents as $index => $document) {

			OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad($eAccount['class']),
				'date' => $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'TEST valeur commune '.$index,
				'document' => $document,
				'documentDate' => NULL,
				'amount' => 100.00,
				'type' => $index === 0 ? Operation::DEBIT : Operation::CREDIT,
				'vatRate' => 0,
			]);

		}

		$cOperation = OperationLib::getByHash($hash);

		$this->assertEquals(count($documents), $cOperation->count(), 'le groupe posé compte '.count($documents).' écritures');

		return $cOperation;

	}

	/** La balise du champ d'une propriété dans le panneau rendu. */
	private function getInput(string $panel, string $property): ?string {

		if(preg_match('/<input[^>]*name="'.$property.'"[^>]*>/', $panel, $matches) === 0) {
			return NULL;
		}

		return $matches[0];

	}

	/** Le panneau tel que la page le rend, pour lire le champ proposé à l'utilisateur. */
	private function render(\Collection $cOperation, array $properties): string {

		$properties = Operation::validateBatchProperties($properties);

		// AccountingTest ne charge la structure qu'avec son id et sa version, alors que le panneau lit
		// son exercice pour afficher le récapitulatif : il est posé ici, comme StructureLib::load() le
		// ferait dans une vraie requête.
		$eStructure = new \structure\Structure($this->eStructure->getArrayCopy());
		$eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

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
