<?php
namespace loan;

class Loan extends LoanElement {

	/**
	 * Les administrateurs et les comptables, ceux-ci pour les liens posés sur les écrans de comptabilité
	 * qu'ils voient tous les jours (Q5 du plan, tranchée le 2026-10-22).
	 */
	public function canRead(): bool {

		$eStructure = \structure\Structure::getConnected();

		return ($eStructure->canManage() or $eStructure->canObserveAccounting());

	}

	public function canWrite(): bool {

		$eStructure = \structure\Structure::getConnected();

		return ($eStructure->canManage() or $eStructure->canManageAccounting());

	}

	public function isPlanned(): bool {

		$this->expects(['status']);

		return ($this['status'] === Loan::PLANNED);

	}

	/** « Le contrat est signé » : seul un emprunt envisagé le devient. */
	public function acceptSign(): bool {
		return $this->isPlanned();
	}

	public function assertSign(): bool {
		return ($this->canWrite() and $this->acceptSign());
	}

	public function isSettled(): bool {

		$this->expects(['endedAt']);

		return ($this['endedAt'] !== NULL);

	}

	/**
	 * Un recalage repart du tableau de la banque : un envisagé n'en a pas encore, et un emprunt soldé ne doit
	 * plus rien d'où repartir. Ses recalages ne se modifient ni ne se suppriment plus, sans quoi le capital
	 * remboursé au solde changerait sans qu'on le voie.
	 */
	public function acceptRealign(): bool {
		return ($this->isPlanned() === FALSE and $this->isSettled() === FALSE);
	}

	public function assertRealign(): bool {
		return ($this->canWrite() and $this->acceptRealign());
	}

	/** Un emprunt signé se solde, et un emprunt soldé change la date de son solde par le même geste. */
	public function acceptSettle(): bool {
		return ($this->isPlanned() === FALSE);
	}

	public function assertSettle(): bool {
		return ($this->canWrite() and $this->acceptSettle());
	}

	/** Un solde s'annule : l'emprunt reprend ses échéances du contrat et de ses recalages, comme avant le solde. */
	public function acceptUnsettle(): bool {
		return $this->isSettled();
	}

	/** La date de la dernière échéance du contrat, celle d'où l'emprunt ne doit plus rien. */
	public function getLastDueAt(int $dues): string {

		$this->expects(['firstDueAt', 'frequency']);

		return ScheduleLib::getDueDate($this['firstDueAt'], ($dues - 1) * intdiv(12, LoanSetting::PERIODS_BY_YEAR[$this['frequency']]));

	}

	/**
	 * Une étape qui compare deux propriétés ne juge que si l'autre a été construite : sinon l'autre porte
	 * déjà son refus, et l'emprunt ne s'écrit pas.
	 */
	public static function properties(\PropertyList $l): void {

		// Un compte d'emprunt est un 16, sauf les primes de remboursement et les intérêts courus, qui ne portent pas de capital
		$l->property('accountLabel')
			->addAfterCheck('loan', function(?string &$accountLabel): bool {

				if($accountLabel === NULL) {
					return TRUE;
				}

				$accountLabel = \account\AccountLabelLib::pad($accountLabel);

				return (
					\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::LOANS_CLASS) and
					\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::BOND_PREMIUM_CLASS) === FALSE and
					\account\AccountLabelLib::isFromClasses($accountLabel, \account\AccountSetting::LOAN_ACCRUED_INTERESTS_CLASSES) === FALSE
				);

			});

		// Un envisagé n'a pas encore de prélèvements : le compte posté avec lui, par un formulaire passé de « Signé »
		// à « Envisagé » ou par une requête forgée, ne s'écrit pas. Le statut ne se modifie pas : seule la création le construit
		$l->property('bankAccount')
			->addAfterCheck('planned', function(?\bank\BankAccount &$eBankAccount, \PropertyList $l): bool {

				if(($l->isBuilt('status') or $this->exists()) and $this['status'] === Loan::PLANNED) {
					$eBankAccount = new \bank\BankAccount();
				}

				return TRUE;

			});

		// Un compte désactivé ne reçoit plus d'opération : il ne se choisit plus, mais l'emprunt qui le porte
		// déjà le garde, sans quoi chaque modification forcerait à le retirer
		$l->property('bankAccount')
			->addAfterCheck('unknown', function(?\bank\BankAccount &$eBankAccount): bool {

				if($eBankAccount->empty()) {
					return TRUE;
				}

				$isKept = ($this->exists() and $this['bankAccount']->notEmpty() and $this['bankAccount']->is($eBankAccount));

				$eBankAccount = \bank\BankAccountLib::getById($eBankAccount['id']);

				return (
					$eBankAccount->notEmpty() and
					($eBankAccount['status'] === \bank\BankAccount::ACTIVE or $isKept)
				);

			});

		$l->property('thirdParty')
			->addAfterCheck('unknown', function(?\thirdParty\ThirdParty &$eThirdParty): bool {

				if($eThirdParty->empty()) {
					return TRUE;
				}

				$eThirdParty = \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

				return $eThirdParty->notEmpty();

			});

		// Un contrat modifié garde son solde dans ses échéances : le solde d'un emprunt qui ne courait plus à
		// cette date ne s'appliquerait plus, et l'emprunt resterait soldé sans ligne de solde où l'annuler
		$l->property('releasedAt')
			->addAfterCheck('settlement', function(string $releasedAt): bool {

				if($this->exists() === FALSE or $this['endedAt'] === NULL) {
					return TRUE;
				}

				return ($this['endedAt'] >= $releasedAt);

			});

		// Un contrat modifié garde aussi ses recalages dans ses échéances : chacun se juge sur le tableau des
		// recalages qui le précèdent, comme à sa saisie (`Realignment::date.withinDues`). Chaque étape laisse
		// sur l'élément, sous une clé à elle, la date du recalage que son message donne
		$l->property('releasedAt')
			->addAfterCheck('realignment', function(string $releasedAt): bool {

				if($this->exists() === FALSE or $this['cRealignment']->empty()) {
					return TRUE;
				}

				$this['firstRealignedAt'] = min($this['cRealignment']->getColumn('date'));

				return ($releasedAt <= $this['firstRealignedAt']);

			});

		$l->property('dues')
			->addAfterCheck('realignment', function(int $dues, \PropertyList $l): bool {

				if($this->exists() === FALSE or $this['cRealignment']->empty() or $l->isBuilt(['firstDueAt', 'frequency']) === FALSE) {
					return TRUE;
				}

				$eLoanRunning = clone $this;
				$eLoanRunning['endedAt'] = NULL;
				$eLoanRunning['dues'] = $dues;

				$cRealignmentBefore = new \Collection();

				foreach($this['cRealignment'] as $eRealignment) {

					$table = ScheduleLib::computeTable($eLoanRunning, $cRealignmentBefore);

					if($eRealignment['date'] >= $table[array_key_last($table)]['date']) {
						$this['outsideRealignedAt'] = $eRealignment['date'];
						return FALSE;
					}

					$cRealignmentBefore[] = $eRealignment;

				}

				return TRUE;

			})
			->addAfterCheck('settlement', function(int $dues, \PropertyList $l): bool {

				if($this->exists() === FALSE or $this['endedAt'] === NULL or $l->isBuilt(['firstDueAt', 'frequency']) === FALSE) {
					return TRUE;
				}

				$eLoanRunning = clone $this;
				$eLoanRunning['endedAt'] = NULL;
				$eLoanRunning['dues'] = $dues;

				$table = ScheduleLib::computeTable($eLoanRunning, $this['cRealignment']);

				return ($this['endedAt'] < $table[array_key_last($table)]['date']);

			});

		$l->property('firstDueAt')
			->addAfterCheck('afterRelease', function(string $firstDueAt, \PropertyList $l): bool {

				if($l->isBuilt('releasedAt') === FALSE) {
					return TRUE;
				}

				return ($firstDueAt > $this['releasedAt']);

			});

		// La dernière échéance solde le capital : un différé qui couvre toutes les échéances ne laisserait aucune échéance où l'amortir
		$l->property('deferral')
			->addAfterCheck('belowDues', function(int $deferral, \PropertyList $l): bool {

				if($l->isBuilt('dues') === FALSE) {
					return TRUE;
				}

				return ($deferral < $this['dues']);

			});

		$l->property('deferralType')
			->required(fn(\PropertyList $l): bool => (
				$l->isBuilt('deferral') and
				$this['deferral'] !== 0
			))
			// Sans différé, le type posté par un formulaire resté ouvert sur un différé ne veut plus rien dire
			->addAfterCheck('withoutDeferral', function(?string &$deferralType, \PropertyList $l): bool {

				if($l->isBuilt('deferral') and $this['deferral'] === 0) {
					$deferralType = NULL;
				}

				return TRUE;

			})
			// Un différé allongé sous un recalage décale ses échéances : le tableau recalé doit toujours finir
			// sur un capital remboursé, comme à la saisie du recalage (`Realignment::dues.amortized`). Le différé
			// se juge une fois son type connu, qui décide si l'intérêt s'ajoute au capital
			->addAfterCheck('realignment', function(?string $deferralType, \PropertyList $l): bool {

				if($this->exists() === FALSE or $this['cRealignment']->empty() or $l->isBuilt(['firstDueAt', 'frequency', 'dues', 'deferral']) === FALSE) {
					return TRUE;
				}

				$this['lastRealignedAt'] = max($this['cRealignment']->getColumn('date'));

				$eLoanRunning = clone $this;
				$eLoanRunning['endedAt'] = NULL;
				$eLoanRunning['deferralType'] = $deferralType;

				$table = ScheduleLib::computeTable($eLoanRunning, $this['cRealignment']);

				return ($table[array_key_last($table)]['remaining'] === 0.0);

			});

		$l->property('knownAt')
			->addAfterCheck('withinDues', function(?string $knownAt, \PropertyList $l): bool {

				if($knownAt === NULL) {
					return TRUE;
				}

				if($l->isBuilt(['firstDueAt', 'dues', 'frequency']) === FALSE) {
					return TRUE;
				}

				return ($knownAt >= $this['firstDueAt'] and $knownAt <= $this->getLastDueAt($this['dues']));

			});

		// Le solde tombe pendant l'emprunt : pas avant le déblocage, ni après une dernière échéance qui solde déjà tout.
		// Son annulation (`unsettle`) le remet à NULL, que les étapes laissent passer.
		$l->property('endedAt')
			->required(fn(\PropertyList $l) => ($l->for !== 'unsettle'))
			->addAfterCheck('withinDues', function(?string $endedAt): bool {

				if($endedAt === NULL) {
					return TRUE;
				}

				$eLoanRunning = clone $this;
				$eLoanRunning['endedAt'] = NULL;

				$table = ScheduleLib::computeTable($eLoanRunning, $this['cRealignment']);

				// La dernière échéance reste sur l'élément, pour que le refus dise les deux dates
				$this['lastDueAt'] = $table[array_key_last($table)]['date'];

				return ($endedAt >= $this['releasedAt'] and $endedAt < $this['lastDueAt']);

			})
			// Un recalage daté après le solde ne s'appliquerait jamais : le solde vient après le dernier
			->addAfterCheck('afterRealignment', function(?string $endedAt): bool {

				if($endedAt === NULL) {
					return TRUE;
				}

				$dates = $this['cRealignment']->getColumn('date');

				return ($dates === [] or $endedAt >= max($dates));

			});

		$l->property('knownCapital')
			->addAfterCheck('knownBoth', function(?float $knownCapital, \PropertyList $l): bool {

				if($l->isBuilt('knownAt') === FALSE) {
					return TRUE;
				}

				return (($this['knownAt'] === NULL) === ($knownCapital === NULL));

			})
			// Seul un différé total ajoute des intérêts au capital : sans lui, ce qui reste dû ne dépasse jamais ce qui a été emprunté
			->addAfterCheck('aboveCapital', function(?float $knownCapital, \PropertyList $l): bool {

				if($knownCapital === NULL) {
					return TRUE;
				}

				if($l->isBuilt(['capital', 'deferralType']) === FALSE) {
					return TRUE;
				}

				return ($knownCapital <= $this['capital'] or $this['deferralType'] === Loan::TOTAL);

			});

	}

}
?>
