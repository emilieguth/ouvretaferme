<?php
namespace hr;

class Teammate extends TeammateElement {

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	/**
	 * Écrire l'équipe du planning revient à qui gère, comme les lire. Le droit se dit ici plutôt que par le défaut
	 * d'`Element`, qui fait suivre l'écriture à la lecture : l'API le juge sous ce nom
	 * (`ModuleApi::validateGesture()`), et une lecture ouverte un jour à l'équipe n'ouvrirait pas l'écriture.
	 */
	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public function acceptCreate(): bool {

		$this->expects(['structure']);
		return $this['structure']->acceptProduction();

	}

	/**
	 * Une personne sort du planning tant qu'une de ses périodes n'est pas finie.
	 */
	public function acceptLeave(): bool {

		$this->expects(['cPresence']);

		return $this['cPresence']->find(fn(Presence $ePresence) => $ePresence->isOpenOn(\Clock::date()))->notEmpty();

	}

	/**
	 * Aucune période ouverte n'a commencé : la sortie n'est qu'une arrivée annulée.
	 */
	public function isComing(): bool {

		$this->expects(['cPresence']);

		return $this['cPresence']->find(fn(Presence $ePresence) => (
			$ePresence->isOpenOn(\Clock::date()) and
			$ePresence->isComing() === FALSE
		))->empty();

	}

	public function assertLeave(): bool {
		return ($this->acceptLeave() and $this->canWrite());
	}

	public static function getSelection(): array {

		return parent::getSelection() + [
			// `name` en premier : un menu déroulant prend le deuxième champ de l'élément pour libellé, comme pour
			// `Member::getSelection()`.
			'user' => [
				'name' => new \Sql('IF(firstName IS NULL, lastName, CONCAT(firstName, " ", lastName))'),
				'vignette',
				'firstName', 'lastName',
				'status', 'visibility'
			],
		];

	}

	public static function properties(\PropertyList $l): void {

		$l->property('user')
			->addAfterCheck('member', function(\user\User $eUser): bool {

				$this->expects(['structure']);

				// Tout statut : une personne sans compte est rattachée sortie (`MemberLib::createGhostUser()`),
				// et un ancien membre peut revenir travailler sans avoir retrouvé d'accès.
				return \structure\MemberLib::isMember($eUser, $this['structure'], NULL);

			})
			->addAfterCheck('duplicate', function(\user\User $eUser): bool {

				$this->expects(['structure']);

				return TeammateLib::isTeammate($this['structure'], $eUser) === FALSE;

			});

	}

}
?>
