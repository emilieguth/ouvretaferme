<?php
return new class extends \data\UpgradeLib {

	/*
	 * Wero devient un mode de règlement fourni par défaut (`payment\MethodLib::WERO`) : une ligne modèle (structure NULL),
	 * que `MethodLib::duplicateForStructure()` recopie à chaque structure créée ensuite, et sa copie dans chaque structure
	 * qui porte déjà le référentiel.
	 *
	 * Une structure qui a créé son propre mode Wero, actif ou désactivé, ne reçoit pas de copie : elle aurait deux Wero, et
	 * la contrainte `(structure, fqn)` ne voit pas le sien, qui n'a pas de fqn. Son mode devient le mode fourni par la reprise
	 * des étapes 2 et 3 de `migration/2026-12-09-wero-reference.md`, jouée en production avant ou après ce script.
	 * Un mode Wero supprimé par la structure ne compte pas. Les structures sans aucune copie du référentiel (les fermes
	 * école) n'en reçoivent pas davantage.
	 */

	const NAME = 'Wero';

	public function check(): bool {

		return (
			$this->hasReference() and
			$this->getStructuresToFill() === []
		);

	}

	public function run(): void {

		if($this->hasReference() === FALSE) {

			// Le fqn, l'absence de structure et le paiement hors ligne font la ligne du référentiel, qu'aucun formulaire ne
			// saisit, comme `MethodLib::getOrCreateSumupTemplate()` les pose
			$eMethod = new \payment\Method([
				'structure' => new \structure\Structure(),
				'fqn' => \payment\MethodLib::WERO,
				'online' => FALSE,
			]);

			$fw = new \FailWatch();

			$eMethod->build(\payment\MethodLib::getPropertiesCreate(), [
				'name' => self::NAME,
				'customerType' => \payment\Method::ALL,
				'status' => \payment\Method::ACTIVE,
			]);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Method '.\payment\MethodLib::WERO.' is refused: '.$fw->getLast()));

			\payment\MethodLib::create($eMethod);

		}

		foreach($this->getStructuresToFill() as $structure) {

			// La copie de la ligne modèle, que `build()` a jugée à sa création : `duplicateForStructure()` recopie de même
			// sans rien juger, et elle lit la sélection complète du module, qu'un script ne lit pas
			\payment\MethodLib::create(new \payment\Method([
				'structure' => new \structure\Structure(['id' => $structure]),
				'fqn' => \payment\MethodLib::WERO,
				'name' => self::NAME,
				'online' => FALSE,
				'customerType' => \payment\Method::ALL,
				'status' => \payment\Method::ACTIVE,
			]));

		}

	}

	private function hasReference(): bool {

		return \payment\Method::model()
			->whereStructure(NULL)
			->whereFqn(\payment\MethodLib::WERO)
			->exists();

	}

	/**
	 * Les structures qui portent le référentiel, sans mode Wero fourni non supprimé ni mode Wero qu'elles ont créé
	 * (`MethodLib::getCreatedWero()`, la règle que la reprise range).
	 *
	 * @return int[]
	 */
	private function getStructuresToFill(): array {

		$structuresWithWero = \payment\MethodLib::getCreatedWero()
			->getColumnCollection('structure')
			->getIds();

		return \structure\Structure::model()
			->select(['id'])
			->where(new \payment\MethodModel()
				->whereStructure(new \Sql('m1.id'))
				->whereFqn('!=', NULL)
				->existsSql())
			->where('NOT '.new \payment\MethodModel()
				->whereStructure(new \Sql('m1.id'))
				->whereFqn(\payment\MethodLib::WERO)
				->whereStatus('!=', \payment\Method::DELETED)
				->existsSql())
			->whereId('NOT IN', $structuresWithWero, if: $structuresWithWero !== [])
			->getColumn('id');

	}

};
?>
