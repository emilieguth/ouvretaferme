<?php
namespace proof;

class DistinctLib extends DistinctCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['source'];
	}

	public static function createByProof(Distinct $e): void {

		$e->expects(['proof', 'source']);

		Proof::model()->beginTransaction();

			$eProof = Proof::model()
				->select(array_merge(['id', 'duplicateOf', 'invoicing'], MatchLib::PROPERTIES))
				->whereId($e['proof'])
				->getForUpdate();

			$isDuplicate = ($e['source'] === Distinct::PROOF and $eProof->notEmpty() and $eProof['duplicateOf']->notEmpty());
			$isInvoicing = ($e['source'] === Distinct::INVOICING and $eProof->notEmpty() and $eProof['invoicing']->notEmpty());

			if($isDuplicate) {
				$e['proof'] = $eProof['duplicateOf'];
				$e['other'] = $eProof;
			} else if($isInvoicing) {
				$e['proof'] = $eProof;
				$e['invoicing'] = $eProof['invoicing'];
			}

			if($isDuplicate or $isInvoicing) {

				self::create($e);

				MatchLib::match($eProof);
				ProofLib::update($eProof, ['duplicateOf', 'invoicing']);

			} else {
				Distinct::fail('source.nothing');
			}

		Proof::model()->commit();

	}

	/**
	 * Les « Garder les deux » d'un justificatif, qu'il soit le premier déposé (`proof`) ou son doublon probable
	 * (`other`), pour l'historique de sa fiche (`HistoryLib::getByProof()`). L'auteur n'est lu que pour qui gère la
	 * comptabilité.
	 */
	public static function getByProof(Proof $eProof, bool $withAuthor): \Collection {

		return Distinct::model()
			->select(['id', 'proof', 'source', 'other', 'invoicing', 'createdAt'] + ($withAuthor ? ['createdBy' => ['firstName', 'lastName']] : []))
			->or(
				fn() => $this->whereProof($eProof),
				fn() => $this->whereOther($eProof),
			)
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	public static function deleteByProof(Proof $eProof): void {

		$cDistinct = Distinct::model()
			->select('id')
			->or(
				fn() => $this->whereProof($eProof),
				fn() => $this->whereOther($eProof),
			)
			->getCollection();

		foreach($cDistinct as $eDistinct) {
			self::delete($eDistinct);
		}

	}

}
?>
