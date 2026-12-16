<?php
return new class extends \data\UpgradeLib {

	/**
	 * Une AMAP née avant que sa création lui pose une fenêtre de commande n'en a pas, ou l'a vidée dans
	 * Paramètres, qui l'acceptait : elle ne pouvait plus poser de dates. Le script lui pose la fenêtre
	 * qu'une AMAP reçoit désormais en naissant, que le bureau déplace ensuite dans Paramètres.
	 *
	 * Les valeurs sont écrites ici et non lues sur `Configuration::ORDER_WINDOW_DEFAULT` : le script part
	 * avant le code qui la déclare, et ce qu'il a écrit ne change pas si elle change ensuite.
	 * `AmapOrderWindowDefaultTest` vérifie que les deux disent la même chose.
	 *
	 * Une configuration à laquelle manque une seule borne reçoit la fenêtre entière : le formulaire
	 * refusait une fenêtre à moitié posée, aucune ne devrait donc exister.
	 *
	 * Entre ce script et le déploiement du code qui pose la fenêtre à la création, l'ancien code crée
	 * encore des AMAP sans elle. `check()` repasse alors à faux, et le `data/upgrade` de ce déploiement
	 * les reprend.
	 */
	const WINDOW = [
		'orderStartDays' => 3,
		'orderStartTime' => '08:00:00',
		'orderEndDays' => 1,
		'orderEndTime' => '23:59:00',
	];

	public function check(): bool {

		return $this->getConfigurationsWithoutWindow()->empty();

	}

	public function run(): void {

		$cConfiguration = $this->getConfigurationsWithoutWindow();

		if($cConfiguration->notEmpty()) {
			\amap\ConfigurationLib::updateCollection($cConfiguration, new \amap\Configuration(self::WINDOW), array_keys(self::WINDOW));
		}

	}

	private function getConfigurationsWithoutWindow(): \Collection {

		return \amap\Configuration::model()
			->select(['id'])
			->or(
				fn() => $this->whereOrderStartDays(NULL),
				fn() => $this->whereOrderStartTime(NULL),
				fn() => $this->whereOrderEndDays(NULL),
				fn() => $this->whereOrderEndTime(NULL)
			)
			->getCollection();

	}

};
?>
