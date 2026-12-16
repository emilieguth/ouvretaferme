<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le mode de règlement « Cagnotte » redevient actif dans chaque structure qui a ouvert une cagnotte à un client
	 * après l'avoir désactivé : le règlement d'une vente ne la proposait pas
	 * (`migration/2026-12-08-cagnotte-mode-desactive.md`).
	 */
	public function check(): bool {

		return $this->getMethods()->empty();

	}

	public function run(): void {

		foreach($this->getMethods() as $eMethod) {

			$eMethod['status'] = \payment\Method::ACTIVE;
			\payment\MethodLib::update($eMethod, ['status']);

		}

	}

	private function getMethods(): \Collection {

		return \payment\Method::model()
			->select(['id', 'structure', 'fqn', 'status'])
			->whereFqn(\payment\MethodLib::WALLET)
			->whereStatus(\payment\Method::INACTIVE)
			->whereStructure('IN', new \selling\CustomerModel()
				->select('structure')
				->whereWallet('!=', NULL)
				->getSql())
			->getCollection();

	}

};
?>
