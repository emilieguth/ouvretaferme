<?php
namespace proof;

/**
 * « Corriger le tiers » et « Corriger le type » sur plusieurs justificatifs à la fois, depuis la liste « À
 * traiter » (décidé le 2026-12-14) : une vérification qui range chaque pièce en traitée ou ignorée avec sa
 * raison, sans rien écrire, puis la correction, une pièce à la fois. Chaque pièce suit la correction d'une
 * propriété depuis sa fiche (`proof:doQuick`) : le droit et l'état de la pièce (`Proof::acceptCorrectProperty()`),
 * `build()` sur la seule propriété, qui pose le bit de `edited`, l'enregistrement par `ProofLib::update()`, puis
 * le journal de la correction et, pour le tiers, son SIREN et sa propagation (`ProofLib::completeCorrect()`).
 */
class CorrectBatchLib {

	/** La même borne que l'écriture par lot, une page de la liste (`WritingBatchLib::LIMIT`). */
	const LIMIT = WritingBatchLib::LIMIT;

	/** Ce qui se corrige en masse : le tiers reconnu, et la nature, que la liste appelle le type. */
	const PROPERTIES = ['thirdParty', 'nature'];

	// Les raisons d'ignorer une pièce, dans l'ordre où elles se jugent
	const WRITTEN = 'written';
	const LOCKED = 'locked';
	const UNCHANGED = 'unchanged';
	const DIRECTION = 'direction';
	const REFUSED = 'refused';

	// Les refus du lot entier
	const BATCH_EMPTY = 'empty';
	const BATCH_LIMIT = 'limit';
	const BATCH_VALUE = 'value';

	/** Les justificatifs de la sélection, dans son ordre, tels que la fiche les corrige. */
	public static function getByIds(array $ids): \Collection {

		$ids = array_slice(array_values(array_unique(array_map(intval(...), $ids))), 0, self::LIMIT + 1);

		if($ids === []) {
			return new \Collection();
		}

		$cProof = Proof::model()
			->select(Proof::getSelection())
			->whereId('IN', $ids)
			->getCollection(index: 'id');

		$cProofSorted = new \Collection();

		foreach($ids as $id) {

			if($cProof->offsetExists($id)) {
				$cProofSorted[$id] = $cProof[$id];
			}

		}

		self::fill($cProofSorted);

		return $cProofSorted;

	}

	/** Ce que la fiche lit avant une correction (`ProofPage::applyElement()`, `proof.p.php`). */
	private static function fill(\Collection $cProof): void {

		ProofLib::fillLinks($cProof);
		ProofLib::fillVatRequired($cProof);
		ProofLib::fillDocumented($cProof);

	}

	/**
	 * Ce qui refuse le lot entier : une sélection vide ou trop grande, une propriété hors de celles qui se
	 * corrigent en masse, une valeur qui n'en est pas une. `NULL` quand le lot se juge pièce par pièce.
	 */
	public static function getBatchRefusal(\Collection $cProof, string $property, mixed $value): ?string {

		if($cProof->empty()) {
			return self::BATCH_EMPTY;
		}

		if($cProof->count() > self::LIMIT) {
			return self::BATCH_LIMIT;
		}

		$isValue = match($property) {
			'thirdParty' => \thirdParty\ThirdPartyLib::getById(var_filter($value, '?int'))->notEmpty(),
			'nature' => in_array($value, Proof::model()->getPropertyEnum('nature'), TRUE),
		};

		return $isValue ? NULL : self::BATCH_VALUE;

	}

	/**
	 * La vérification, sans rien écrire : les pièces traitées, et les ignorées avec leur raison, chacune avec la
	 * valeur qu'elle porte et celle que la correction lui donnerait (décidé le 2026-12-14 : la valeur avant et
	 * après se voit avant de valider). Le tiers se rend en élément, la nature en valeur.
	 *
	 * @return array{refusal: ?string, treated: array<int, array{before: mixed, after: mixed}>, ignored: array<int, array{reason: string, before: mixed, after: mixed}>}
	 */
	public static function check(\structure\Structure $eStructure, \Collection $cProof, string $property, mixed $value): array {

		$eStructure->validate('canProof');

		if(in_array($property, self::PROPERTIES, TRUE) === FALSE) {
			throw new \NotExpectedAction('Property');
		}

		$checked = [
			'refusal' => self::getBatchRefusal($cProof, $property, $value),
			'treated' => [],
			'ignored' => [],
		];

		if($checked['refusal'] !== NULL) {
			return $checked;
		}

		$after = match($property) {
			'thirdParty' => \thirdParty\ThirdPartyLib::getById(var_filter($value, '?int')),
			'nature' => $value,
		};

		foreach($cProof as $eProof) {

			$reason = self::checkProof($eProof, $property, $value);
			$values = ['before' => $eProof[$property], 'after' => $after];

			if($reason === NULL) {
				$checked['treated'][$eProof['id']] = $values;
			} else {
				$checked['ignored'][$eProof['id']] = ['reason' => $reason] + $values;
			}

		}

		return $checked;

	}

	/**
	 * La correction, une pièce à la fois et une transaction par pièce, chacune relue et rejugée : une pièce qui
	 * change entre la vérification et la correction est ignorée et comptée, sans défaire les autres.
	 *
	 * `write()` s'appelle hors de toute transaction : le `rollBack()` d'une pièce refusée vide la pile entière
	 * (`Module::rollBack()`, sans savepoint), donc une transaction ouverte autour perdrait les pièces déjà corrigées.
	 * Les refus de `build()` passent aussi par la chaîne d'erreur : l'appelant ne les conclut par aucun
	 * `$fw->validate()`, il lit `ignored`.
	 *
	 * @return array{refusal: ?string, corrected: int[], ignored: array<int, string>}
	 */
	public static function write(\structure\Structure $eStructure, array $ids, string $property, mixed $value): array {

		$eStructure->validate('canProof');

		if(in_array($property, self::PROPERTIES, TRUE) === FALSE) {
			throw new \NotExpectedAction('Property');
		}

		$cProof = self::getByIds($ids);

		$corrected = [
			'refusal' => self::getBatchRefusal($cProof, $property, $value),
			'corrected' => [],
			'ignored' => [],
		];

		if($corrected['refusal'] !== NULL) {
			return $corrected;
		}

		foreach($cProof->getIds() as $id) {

			$reason = self::writeProof($id, $property, $value);

			if($reason === NULL) {
				$corrected['corrected'][] = $id;
			} else {
				$corrected['ignored'][$id] = $reason;
			}

		}

		return $corrected;

	}

	private static function writeProof(int $id, string $property, mixed $value): ?string {

		$fw = new \FailWatch();

		Proof::model()->beginTransaction();

		try {

			$eProof = Proof::model()
				->select(Proof::getSelection())
				->whereId($id)
				->option('for-update')
				->get();

			// Rien n'est écrit avant le jugement de la pièce : la transaction se referme sans rien défaire
			if($eProof->empty()) {
				Proof::model()->commit();
				return self::REFUSED;
			}

			self::fill(new \Collection([$eProof]));

			$reason = self::checkProof($eProof, $property, $value);

			if($reason !== NULL) {
				Proof::model()->commit();
				return $reason;
			}

			// Comme `proof:doQuick` : la valeur d'avant pour le journal, puis la seule propriété construite et enregistrée
			$eProofOld = clone $eProof;

			$properties = new \PropertyList('update');
			$eProof->build([$property], [$property => $value], $properties);

			$fw->validate();

			ProofLib::update($eProof, $properties->getBuilt());

			$fw->validate();

			ProofLib::completeCorrect($eProofOld, $eProof, $property);

			Proof::model()->commit();

			return NULL;

		} catch(\FailAction) {

			Proof::model()->rollBack();

			return self::REFUSED;

		}

	}

	/** Le jugement d'une pièce, sans rien écrire : la première raison qui tient, ou `NULL`. */
	private static function checkProof(Proof $eProof, string $property, mixed $value): ?string {

		// Une pièce déjà écrite garde le tiers et la nature de ses écritures : sa fiche se corrige une à une
		if(
			Operation::model()->whereProof($eProof)->exists() or
			WritingLib::getOperationByNumber($eProof)->notEmpty()
		) {
			return self::WRITTEN;
		}

		if($eProof->canWrite() === FALSE or $eProof->acceptCorrectProperty($property) === FALSE) {
			return self::LOCKED;
		}

		$isUnchanged = match($property) {
			'thirdParty' => $eProof['thirdParty']->is(new \thirdParty\ThirdParty(['id' => (int)$value])),
			'nature' => ($eProof['nature'] === $value),
		};

		if($isUnchanged) {
			return self::UNCHANGED;
		}

		// Une nature qui n'a qu'un sens ne se pose pas sur une pièce de l'autre sens (décidé le 2026-12-14)
		if($property === 'nature') {

			$direction = Proof::getNatureDirection($value);

			if($direction !== NULL and $eProof['direction'] !== NULL and $direction !== $eProof['direction']) {
				return self::DIRECTION;
			}

		}

		return NULL;

	}

}
?>
