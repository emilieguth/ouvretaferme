<?php
namespace loan;

class Realignment extends RealignmentElement {

	public function canRead(): bool {

		$this->expects(['loan']);

		return $this['loan']->canRead();

	}

	public function canWrite(): bool {

		$this->expects(['loan']);

		return $this['loan']->canWrite();

	}

	/** L'état est celui de l'emprunt, pour la création comme pour la modification et la suppression. */
	public function acceptWrite(): bool {

		$this->expects(['loan']);

		return $this['loan']->acceptRealign();

	}

	/**
	 * Seul le dernier recalage se modifie ou se supprime : un recalage suivant a été saisi sur le tableau
	 * qu'il produisait, et ne s'y appliquerait plus, ou plus à la même échéance.
	 */
	public function acceptUpdate(): bool {

		$this->expects(['loan', 'date']);

		return (
			$this->acceptWrite() and
			$this['date'] === max($this['loan']['cRealignment']->getColumn('date'))
		);

	}

	public function acceptDelete(): bool {
		return $this->acceptUpdate();
	}

	/**
	 * Les étapes lisent l'emprunt complet et ses autres recalages (`LoanLib::getSelection()`), que la page
	 * pose avant le `build()`. Une étape qui compare deux propriétés ne juge que si l'autre a été construite.
	 */
	public static function properties(\PropertyList $l): void {

		// Le recalage vaut après l'échéance de sa date : il tombe entre le déblocage et la dernière échéance, qui solde déjà tout.
		// Cette dernière échéance reste sur l'élément, pour que le refus dise les deux dates.
		$l->property('date')
			->addAfterCheck('withinDues', function(string $date): bool {

				$table = ScheduleLib::computeTable($this['loan'], $this->getOthers());

				$this['lastDueAt'] = $table[array_key_last($table)]['date'];

				return ($date >= $this['loan']['releasedAt'] and $date < $this['lastDueAt']);

			})
			// Deux recalages du même jour ne diraient pas lequel la banque a donné en dernier
			->addAfterCheck('taken', function(string $date): bool {
				return in_array($date, $this->getOthers()->getColumn('date'), TRUE) === FALSE;
			})
			// Un recalage tombe après le dernier, comme seul le dernier se modifie : glissé avant un autre, il
			// changerait le tableau sur lequel celui-ci a été saisi. La date du dernier reste pour le message
			->addAfterCheck('afterLast', function(string $date): bool {

				$cRealignment = $this->getOthers();

				if($cRealignment->empty()) {
					return TRUE;
				}

				$this['lastRealignedAt'] = max($cRealignment->getColumn('date'));

				return ($date > $this['lastRealignedAt']);

			});

		// Un emprunt qui ne doit plus rien se solde : un tableau recalé à zéro continuerait d'aligner des échéances vides
		$l->property('capital')
			->addAfterCheck('settled', fn(float $capital): bool => ($capital > 0));

		// Le taux de ce jour-là, reposté tel quel par le formulaire, ne change rien : il reste celui de l'emprunt et suit sa modification
		$l->property('rate')
			->addAfterCheck('unchanged', function(?float &$rate, \PropertyList $l): bool {

				if($rate !== NULL and $l->isBuilt('date') and $rate === ScheduleLib::getRateAt($this['loan'], $this->getOthers(), $this['date'])) {
					$rate = NULL;
				}

				return TRUE;

			});

		$l->property('dues')
			// Le nombre d'échéances qui restaient ce jour-là, reposté tel quel par le formulaire, ne change rien, comme le taux
			->addAfterCheck('unchanged', function(?int &$dues, \PropertyList $l): bool {

				if($dues !== NULL and $l->isBuilt('date') and $dues === ScheduleLib::countDuesAfter(ScheduleLib::computeTable($this['loan'], $this->getOthers()), $this['date'])) {
					$dues = NULL;
				}

				return TRUE;

			})
			// Les échéances passées et celles qui restent tiennent dans les bornes du contrat (`Loan::dues`)
			->addAfterCheck('withinBounds', function(?int $dues, \PropertyList $l): bool {

				if($dues === NULL or $l->isBuilt('date') === FALSE) {
					return TRUE;
				}

				$table = ScheduleLib::computeTable($this['loan'], $this->getOthers());
				$past = count(array_filter($table, fn(array $row) => $row['date'] <= $this['date']));

				return ($past + $dues <= Loan::model()->getPropertyRange('dues')[1]);

			})
			// Le tableau recalé rembourse tout le capital à sa dernière échéance : trop peu d'échéances pendant un
			// différé le laisseraient finir sur un capital encore dû
			->addAfterCheck('amortized', function(?int $dues, \PropertyList $l): bool {

				if($l->isBuilt(['date', 'capital', 'rate']) === FALSE) {
					return TRUE;
				}

				$cRealignment = $this->getOthers();
				$cRealignment[] = new Realignment([
					'date' => $this['date'],
					'capital' => $this['capital'],
					'rate' => $this['rate'],
					'dues' => $dues,
				]);

				$table = ScheduleLib::computeTable($this['loan'], $cRealignment);

				return ($table[array_key_last($table)]['remaining'] === 0.0);

			});

	}

	/** Les autres recalages de l'emprunt, ceux d'où celui-ci se juge. */
	public function getOthers(): \Collection {

		$this->expects(['loan']);

		return $this['loan']['cRealignment']->find(fn(Realignment $eRealignment) => $eRealignment->is($this) === FALSE);

	}

}
?>
