<?php
namespace amap;

/**
 * Les adhérents qui ont arrêté l'e-mail de la distribution de leur AMAP, depuis le pied de cet
 * e-mail : une ligne par fiche arrêtée, retirée quand elle le redemande.
 *
 * La page d'arrêt s'ouvre sans compte connecté, par une clé signée et non stockée qui nomme la fiche
 * et son AMAP. Elle a son préfixe à elle : la clé d'un rappel par souscription
 * (`RemindLib::getUnsubscribeKey()`) n'y est pas lue, et celle-ci ne l'est pas là-bas.
 */
class RemindStopLib extends RemindStopCrud {

	/**
	 * La clé du lien de pied de l'e-mail de la distribution. Signée et non chiffrée : elle ne cache
	 * rien, elle prouve que le lien vient de l'e-mail parti à cette fiche.
	 */
	public static function getStopKey(\selling\Customer $eCustomer): string {

		$eCustomer->expects(['id', 'structure']);

		return \main\CryptLib::sign('amapRemindStop:'.$eCustomer['structure']['id'].':'.$eCustomer['id'], 'mail');

	}

	/**
	 * La fiche qu'une clé désigne, ou une fiche vide quand la clé est fausse, que la fiche n'est pas
	 * de cette AMAP, qu'elle n'existe plus ou qu'elle n'est plus active : une fiche absorbée par une
	 * fusion est désactivée, et son lien ne vaut plus.
	 *
	 * L'AMAP se lit sur la fiche et se confronte à celle de l'adresse : une clé ne se porte pas d'une
	 * AMAP à l'autre.
	 */
	public static function getByStopKey(\structure\Structure $eStructureAmap, string $key): \selling\Customer {

		$data = \main\CryptLib::verify($key, 'mail');

		if($data === NULL or preg_match('/^amapRemindStop:([0-9]+):([0-9]+)$/', $data, $match) === 0) {
			return new \selling\Customer();
		}

		[, $structureId, $customerId] = $match;

		// Lue sans connexion, avant qu'aucune structure ne soit ouverte, bornée à la
		// fiche que la clé signée désigne.
		$eCustomer = \selling\Customer::model()
			->select(['id', 'structure', 'status'])
			->whereId((int)$customerId)
			->whereStructure($eStructureAmap)
			->whereStatus(\selling\Customer::ACTIVE)
			->get();

		if(
			$eCustomer->empty() or
			(int)$structureId !== $eStructureAmap['id']
		) {
			return new \selling\Customer();
		}

		return $eCustomer;

	}

	public static function getByCustomer(\selling\Customer $eCustomer): RemindStop {

		return RemindStop::model()
			->select(RemindStop::getSelection())
			->whereCustomer($eCustomer)
			->get();

	}

	/** @return list<int> les identifiants des fiches qui ont arrêté l'e-mail dans cette AMAP */
	public static function getCustomersByAmap(\structure\Structure $eStructureAmap): array {

		$eStructureAmap->expects(['id']);

		return RemindStop::model()
			->select('customer')
			->whereAmap($eStructureAmap)
			->getColumn('customer')
			->getIds();

	}

	/**
	 * L'arrêt de l'e-mail pour cette fiche. L'AMAP de la ligne est celle de la fiche, jamais celle
	 * d'une adresse.
	 */
	public static function stop(\selling\Customer $eCustomer): void {

		$eCustomer->expects(['id', 'structure']);

		self::create(new RemindStop([
			'amap' => $eCustomer['structure'],
			'customer' => $eCustomer
		]));

	}

	/** La reprise de l'e-mail : la ligne de la fiche s'en va, et son absence vaut « reçoit ». */
	public static function resume(\selling\Customer $eCustomer): void {

		$eRemindStop = self::getByCustomer($eCustomer);

		if($eRemindStop->notEmpty()) {
			self::delete($eRemindStop);
		}

	}

	/**
	 * Deux clics, ou deux onglets ouverts sur le même lien, n'écrivent qu'une ligne : la seconde
	 * écriture se heurte à `UNIQUE (customer)`, et l'arrêt qu'elle demandait est déjà là.
	 */
	public static function create(RemindStop $e): void {

		try {
			RemindStop::model()->insert($e);
		} catch(\DuplicateException) {
		}

	}

	/**
	 * La fusion de deux fiches d'adhérent : l'arrêt de la fiche absorbée passe à la fiche conservée.
	 *
	 * ⚠️ Supprime avant de déplacer, sur le modèle de `VolunteerLib::updateCustomer()` : `UNIQUE
	 * (customer)` refuse la seconde ligne quand les deux fiches avaient arrêté l'e-mail, et un seul
	 * arrêt suffit à la fiche conservée.
	 */
	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		$eRemindStopFrom = self::getByCustomer($eCustomerFrom);

		if($eRemindStopFrom->empty()) {
			return;
		}

		if(self::getByCustomer($eCustomerTo)->notEmpty()) {
			self::delete($eRemindStopFrom);
		} else {
			$eRemindStopFrom['customer'] = $eCustomerTo;
			self::update($eRemindStopFrom, ['customer']);
		}

	}

}
?>
