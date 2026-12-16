<?php
namespace proof;

/**
 * « Mettre à la corbeille » plusieurs justificatifs à la fois, depuis la liste « À traiter » (décidé le
 * 2026-12-14) : une vérification qui range chaque pièce en traitée ou ignorée avec sa raison, sans rien écrire,
 * puis la mise à la corbeille, une pièce à la fois, par `ProofLib::delete()`, comme depuis la fiche
 * (`proof:doDelete`), qui la relit sous verrou et la refuse au même titre que la vérification.
 */
class TrashBatchLib {

	/** La même borne que l'écriture par lot, une page de la liste (`WritingBatchLib::LIMIT`). */
	const LIMIT = WritingBatchLib::LIMIT;

	// Les raisons d'ignorer une pièce, dans l'ordre où `ProofLib::delete()` refuse
	const WRITTEN = 'written';
	const ATTACHED = 'attached';
	const DECLARED = 'declared';
	const LOCKED = 'locked';
	const REFUSED = 'refused';

	// Les refus du lot entier
	const BATCH_EMPTY = 'empty';
	const BATCH_LIMIT = 'limit';

	/** Les justificatifs de la sélection, dans son ordre, tels que la fiche les lit avant de les supprimer. */
	public static function getByIds(array $ids): \Collection {

		$ids = array_slice(array_values(array_unique(array_map(intval(...), $ids))), 0, self::LIMIT + 1);

		if($ids === []) {
			return new \Collection();
		}

		$cProof = Proof::model()
			->select(Proof::getSelection() + [
				'written' => new \Sql(new OperationModel()->whereProof(new \Sql('m1.id'))->existsSql(), 'bool'),
			])
			->whereId('IN', $ids)
			->getCollection(index: 'id');

		$cProofSorted = new \Collection();

		foreach($ids as $id) {

			if($cProof->offsetExists($id)) {
				$cProofSorted[$id] = $cProof[$id];
			}

		}

		ProofLib::fillDocumented($cProofSorted);

		return $cProofSorted;

	}

	public static function getBatchRefusal(\Collection $cProof): ?string {

		if($cProof->empty()) {
			return self::BATCH_EMPTY;
		}

		if($cProof->count() > self::LIMIT) {
			return self::BATCH_LIMIT;
		}

		return NULL;

	}

	/**
	 * La vérification, sans rien écrire : les pièces traitées, et les ignorées avec leur raison.
	 *
	 * @return array{refusal: ?string, treated: int[], ignored: array<int, string>}
	 */
	public static function check(\structure\Structure $eStructure, \Collection $cProof): array {

		$eStructure->validate('canProof');

		$checked = [
			'refusal' => self::getBatchRefusal($cProof),
			'treated' => [],
			'ignored' => [],
		];

		if($checked['refusal'] !== NULL) {
			return $checked;
		}

		foreach($cProof as $eProof) {

			$reason = self::checkProof($eProof);

			if($reason === NULL) {
				$checked['treated'][] = $eProof['id'];
			} else {
				$checked['ignored'][$eProof['id']] = $reason;
			}

		}

		return $checked;

	}

	/**
	 * La mise à la corbeille, une pièce à la fois : `ProofLib::delete()` ouvre sa transaction et relit la pièce
	 * sous verrou. Une pièce qui change entre la vérification et la corbeille est ignorée et comptée, sans
	 * défaire les autres. Une structure dont l'offre ne conserve pas les justificatifs les supprime, comme la
	 * fiche (`ProofLib::acceptStorage()`).
	 *
	 * @return array{refusal: ?string, trashed: int[], ignored: array<int, string>}
	 */
	public static function write(\structure\Structure $eStructure, array $ids): array {

		$eStructure->validate('canProof');

		$cProof = self::getByIds($ids);

		$trashed = [
			'refusal' => self::getBatchRefusal($cProof),
			'trashed' => [],
			'ignored' => [],
		];

		if($trashed['refusal'] !== NULL) {
			return $trashed;
		}

		foreach($cProof as $eProof) {

			$reason = self::checkProof($eProof);

			if($reason === NULL) {
				$reason = self::writeProof($eProof);
			}

			if($reason === NULL) {
				$trashed['trashed'][] = $eProof['id'];
			} else {
				$trashed['ignored'][$eProof['id']] = $reason;
			}

		}

		return $trashed;

	}

	// Les refus de `ProofLib::delete()`, rendus sous la raison que la vérification aurait donnée
	private static function writeProof(Proof $eProof): ?string {

		$fw = new \FailWatch();

		ProofLib::delete($eProof);

		if($fw->ok()) {
			return NULL;
		}

		$fails = array_column($fw->get(), 1);

		$reasons = [
			'Proof::delete.documented' => self::WRITTEN,
			'Proof::delete.attached' => self::ATTACHED,
			'Proof::delete.declared' => self::DECLARED,
			'Proof::delete.status' => self::LOCKED,
		];

		foreach($reasons as $fail => $reason) {

			if(in_array($fail, $fails, TRUE)) {
				return $reason;
			}

		}

		return self::REFUSED;

	}

	/**
	 * Le jugement d'une pièce, sans rien écrire. Une écriture qui porte la pièce, par son rattachement ou par son
	 * numéro (`documented`), passe avant le rapprochement : détacher ne la rendrait pas supprimable.
	 */
	private static function checkProof(Proof $eProof): ?string {

		if($eProof['documented'] or $eProof['written']) {
			return self::WRITTEN;
		}

		if($eProof['attached']) {
			return self::ATTACHED;
		}

		if($eProof['declared']) {
			return self::DECLARED;
		}

		if($eProof->canDelete() === FALSE or $eProof->acceptDelete() === FALSE) {
			return self::LOCKED;
		}

		return NULL;

	}

}
?>
