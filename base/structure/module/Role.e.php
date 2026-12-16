<?php
namespace structure;

class Role extends RoleElement {

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	/**
	 * Écrire un rôle revient à qui gère, comme le lire (role.p.php). Le droit se dit ici plutôt que par le défaut
	 * d'`Element`, qui fait suivre l'écriture à la lecture : l'API le juge sous ce nom
	 * (`ModuleApi::validateGesture()`), et une lecture ouverte un jour à l'équipe n'ouvrirait pas l'écriture.
	 */
	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	/**
	 * Écrire un rôle demande d'administrer la structure (`Structure::canAdminister()`) : à l'écran, cela revient à
	 * `canWrite()`, et sous un jeton de l'API, qui gère y garde la gestion sans l'administration (décidé le
	 * 2026-11-30). Les routes d'écriture de l'API ajoutent ce droit au geste.
	 */
	public function canAdminister(): bool {

		$this->expects(['structure']);
		return $this['structure']->canAdminister();

	}

	public function acceptCreate(): bool {
		return $this['structure']->acceptRoles();
	}

	public function acceptUpdate(): bool {

		$this->expects(['admin', 'visibility', 'fqn']);

		return (
			$this['admin'] === FALSE and
			$this['visibility'] === Role::PUBLIC and
			$this['fqn'] === NULL
		);

	}

	public function acceptDelete(): bool {
		return $this->acceptUpdate();
	}

	/**
	 * Ce que le rôle permet vraiment, droit par droit. La comptabilité, en accès restreint ou intégral,
	 * ouvre aussi l'analyse comptable et le dépôt de justificatifs, quelle que soit leur case : c'est la
	 * règle de `Structure::canAnalyzeAccounting()` et de `Structure::canDepositProof()`, qu'un affichage
	 * des droits doit tenir pour ne pas dire fermé ce qui est ouvert. La méthode recopie la part « rôle »
	 * des droits de `Structure`, et `AccountingAnalyzeRights` tient la parité sur les huit droits.
	 *
	 * `StructureSetting::hasAccountingApp()` n'y entre pas : la présence de la comptabilité est un choix de
	 * la publication, pas un droit que le rôle donne ou retire.
	 */
	public function grants(string $property): bool {

		$this->expects(['admin', 'accounting', $property]);

		// Un administrateur a tous les droits, quelles que soient les cases de son rôle (`Member::isRole()`), sauf sur
		// une copie bornée, dont les cases portent déjà ce qu'il garde.
		if($this['admin'] and $this->isBounded() === FALSE) {
			return TRUE;
		}

		return match($property) {
			'planning', 'accounting', 'learning' => ($this[$property] !== Role::DENIED),
			'accountingAnalyze', 'accountingProof' => ($this[$property] or $this->grants('accounting')),
			'productionObserve', 'productionAnalyze', 'selling', 'commercialisationAnalyze' => $this[$property],
		};

	}

	/**
	 * La copie d'un rôle ramenée aux scopes d'un jeton de l'API (`RoleLib::restrictByScopes()`), qui porte ces scopes :
	 * un rôle lu en base ne les porte jamais, c'est ce qui sépare les deux.
	 */
	public function isBounded(): bool {
		return $this->offsetExists('scopes');
	}

	public function isGhost(): bool {
		return $this['fqn'] === 'ghost';
	}

	public function isProducer(): bool {

		$this->expects(['fqn']);

		return $this['fqn'] === 'producer';

	}

	/**
	 * Ce rôle encadre-t-il le groupe, au lieu d'y adhérer ?
	 *
	 * ⚠️ Le critère est le `fqn` et jamais la portée : `advisor` et `member` portent tous deux
	 * `sections = ALL` dans un réseau, et `admin` seul laisserait le conseiller dehors. Les rôles
	 * d'encadrement sont ceux que le produit crée pour encadrer, et `RoleLib::createForStructure()`
	 * est le seul endroit qui pose ces deux `fqn`.
	 *
	 * ⚠️ Un rôle qu'un groupe se donnera demain n'a pas de `fqn` et tombe donc du côté des
	 * adhérents. C'est le bon défaut : un rôle sur mesure nuance l'adhésion, il ne fabrique pas un
	 * corps enseignant.
	 */
	public function isStaff(): bool {

		$this->expects(['fqn']);

		return in_array($this['fqn'], StructureSetting::ROLE_FQNS, TRUE);

	}

}
?>