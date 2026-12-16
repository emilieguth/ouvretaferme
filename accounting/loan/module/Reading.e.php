<?php
namespace loan;

/** Une lecture se lit et s'écrit comme les emprunts, qu'elle soit encore sans emprunt ou rattachée. */
class Reading extends ReadingElement {

	public function canRead(): bool {
		return new Loan()->canRead();
	}

	public function canWrite(): bool {
		return new Loan()->canWrite();
	}

	/** Une lecture qu'un emprunt garde reste avec lui : elle ne s'annule plus, et part avec l'emprunt. */
	public function acceptCancel(): bool {

		$this->expects(['loan']);

		return $this['loan']->empty();

	}

	/**
	 * La saisie d'un emprunt part d'un document déposé pour elle et qu'aucun emprunt ne garde encore. Un
	 * document en cours de lecture se montre sans formulaire, et `ReadingLib::attach()` ne le rattache pas.
	 */
	public function acceptCreateLoan(): bool {

		$this->expects(['loan', 'purpose']);

		return (
			$this['loan']->empty() and
			$this['purpose'] === Reading::CREATE
		);

	}

	/** Le recalage part, comme la saisie, d'un document déposé pour lui et qu'aucun recalage ne garde encore. */
	public function acceptRealign(): bool {

		$this->expects(['loan', 'purpose']);

		return (
			$this['loan']->empty() and
			$this['purpose'] === Reading::REALIGN
		);

	}

	/**
	 * Le moment avant lequel une lecture encore en cours ne finira plus (`LoanSetting::getReadingStalled()`).
	 * Elle se juge à la lecture, l'état en base ne changeant que par `ReadLib`, qui l'a perdue.
	 */
	public static function getStalledBefore(): string {
		return date('Y-m-d H:i:s', \Clock::timestamp() - LoanSetting::getReadingStalled());
	}

	public function isStalled(): bool {

		$this->expects(['status', 'createdAt']);

		return (
			$this['status'] === Reading::PROCESSING and
			$this['createdAt'] < self::getStalledBefore()
		);

	}

	public function isProcessing(): bool {
		return ($this['status'] === Reading::PROCESSING and $this->isStalled() === FALSE);
	}

	/** Une lecture que la file a perdue se montre comme celle qui s'est interrompue, avec les mêmes issues. */
	public function isInterrupted(): bool {
		return ($this['status'] === Reading::INTERRUPTED or $this->isStalled());
	}

	public function isRead(): bool {
		return ($this['status'] === Reading::READ);
	}

}
?>
