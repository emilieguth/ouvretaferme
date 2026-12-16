<?php
namespace company;

class NatureAccountLib extends NatureAccountCrud {

	/**
	 * Le compte que la structure choisit pour une nature, à la place de celui de la table, pour toutes ses
	 * lignes suivantes de cette nature (R18). Il ne remonte jamais au parc.
	 *
	 * Relu sous verrou comme le choix d'une nature (`DictionaryItemStructureLib::save()`), et pour la même
	 * raison.
	 */
	public static function synchronizeAccount(\structure\Structure $eStructure, string $nature, string $accountNumber): void {

		$eNatureAccount = NatureAccount::model()
			->select(['id', 'accountNumber'])
			->whereStructure($eStructure)
			->whereNature($nature)
			->option('for-update')
			->get();

		if($eNatureAccount->empty()) {

			self::create(new NatureAccount([
				'structure' => $eStructure,
				'nature' => $nature,
				'accountNumber' => $accountNumber,
			]));

			return;

		}

		if($eNatureAccount['accountNumber'] === $accountNumber) {
			return;
		}

		$eNatureAccount['accountNumber'] = $accountNumber;
		$eNatureAccount['updatedAt'] = \Clock::datetime();

		self::update($eNatureAccount, ['accountNumber', 'updatedAt']);

	}

	/**
	 * Retire les comptes choisis par nature que `$classesKept` ne contient pas, à la réinitialisation de
	 * la comptabilité (`ResetLib::reset()`), comme les numéros des fiches. La ligne s'efface plutôt que
	 * de perdre son numéro : elle n'existe que pour le porter, et sans elle la nature revient au compte
	 * de la table.
	 */
	public static function removeAccountNumbers(\structure\Structure $eStructure, array $classesKept): int {

		$cNatureAccount = NatureAccount::model()
			->select('id')
			->whereStructure($eStructure)
			->whereAccountNumber('NOT IN', $classesKept)
			->option('for-update')
			->getCollection();

		foreach($cNatureAccount as $eNatureAccount) {
			self::delete($eNatureAccount);
		}

		return $cNatureAccount->count();

	}

}
?>
