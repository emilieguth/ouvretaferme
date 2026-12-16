<?php
return new class extends \data\UpgradeLib {

	/*
	 * Chaque réseau reçoit le rôle fixe Encadrant que `RoleLib::createForStructure()` pose désormais sur un réseau
	 * neuf. Aucun membre ni aucune invitation ne change de rôle : un réseau qui s'était donné un rôle sur mesure pour
	 * ses encadrants le garde, avec ses membres.
	 *
	 * Le contrôle compte en SQL les réseaux sans le rôle, sans lire la sélection d'un module (`migration/README.md`).
	 * La reprise passe par `RoleLib::createSupervisor()`, qui nomme le rôle comme un réseau neuf le reçoit et vide le
	 * cache des rôles du réseau.
	 *
	 * Un réseau dont un rôle sur mesure s'appelle déjà « Encadrant » ne peut pas recevoir le rôle fixe
	 * (`UNIQUE (structure, name)`), et `createSupervisor()` lève sur lui : le contrôle ne le compte pas et la reprise
	 * le passe. Lever ici arrêterait `data/upgrade` et tous les scripts qui suivent, sur toutes les installations,
	 * pour un nom que seule l'équipe du réseau peut changer. Le nom s'écrit en littéral parce qu'une requête SQL ne
	 * traduit pas : c'est celui de `RoleUi::getFqn('supervisor')`.
	 */
	private const NAME = 'Encadrant';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'structureRole') === FALSE) {
				continue;
			}

			$missing = (int)\structure\Role::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`structure` s WHERE s.type = \'community\' AND s.communityType = \'network\' AND NOT EXISTS (SELECT 1 FROM `'.$base.'`.`structureRole` r WHERE r.structure = s.id AND (r.fqn = \'supervisor\' OR r.name = \''.self::NAME.'\'))');

			if($missing > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		$cStructure = \structure\Structure::model()
			->select(['id', 'type', 'communityType'])
			->whereType(\structure\Structure::COMMUNITY)
			->whereCommunityType(\structure\Structure::NETWORK)
			->getCollection();

		foreach($cStructure as $eStructure) {

			if(\structure\Role::model()->whereStructure($eStructure)->whereName(self::NAME)->exists()) {
				continue;
			}

			\structure\RoleLib::createSupervisor($eStructure);

		}

	}

};
?>
