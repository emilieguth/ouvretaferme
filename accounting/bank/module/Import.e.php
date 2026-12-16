<?php
namespace bank;

class Import extends ImportElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptUpdateAccount(): bool {

		return $this['account']->empty() and in_array($this['status'], [Import::PARTIAL, Import::FULL]);

	}

	public function acceptDelete(): bool {

		$this->expects(['nPaymentClosed']);

		if($this['nPaymentClosed'] > 0) {
			return FALSE;
		}

		if($this['source'] !== Import::PDF or $this['status'] === Import::REFUSED) {
			return TRUE;
		}

		$this->expects(['nCashflowLinked', 'dependents']);

		return ($this['nCashflowLinked'] === 0 and $this['dependents'] === []);

	}

	public function acceptDeleteStatement(): bool {

		return (
			$this['status'] === Import::REFUSED or
			($this['source'] === Import::PDF and $this->isCovering())
		);

	}

	public function isCovering(): bool {
		return in_array($this['status'], [Import::FULL, Import::PARTIAL, Import::NONE]);
	}

	/** Les imports antérieurs à la mise en attente des mouvements ne portent pas la clé. */
	public function getPending(array $matched = []): array {

		$pending = $matched + ($this['result']['pending'] ?? []);

		// MySQL range les clés d'un objet json par longueur puis par ordre alphabétique, l'ordre du relevé est perdu
		uasort($pending, fn(array $entry1, array $entry2) => $entry1['apiOrder'] <=> $entry2['apiOrder']);

		return $pending;

	}

	/** Les mouvements ignorés à la main qu'aucun import ne couvre (R-16i) ; un import lu avant ne porte pas la clé. */
	public function getIgnored(): array {
		return $this['result']['ignored'] ?? [];
	}

	public function hasPending(): bool {
		return $this->getPending() !== [];
	}

	public function acceptPending(): bool {
		return $this['source'] === Import::PDF and $this->hasPending();
	}

	/** Les mouvements du jour frontière qu'un candidat de même montant rend peut-être déjà importés (CL-25). */
	public function hasFrontier(): bool {
		return $this['source'] === Import::PDF and $this->isCovering() and $this['result']['frontier'] !== [];
	}

	public function countFrontier(): int {
		return array_sum(array_column($this['result']['frontier'], 'count'));
	}

	/**
	 * Ce qui attend un geste sur la page des imports : un refus à redéposer ou à supprimer, des mouvements à
	 * trancher, des mouvements du jour frontière à vérifier. Un relevé en lecture attend, mais pas l'utilisateur.
	 */
	public function isTodo(): bool {
		return $this['status'] === Import::REFUSED or $this->hasPending() or $this->hasFrontier();
	}

	public function getPendingByImport(): array {

		$pendingBy = [];

		foreach($this->getPending() as $entry) {

			// Un mouvement qu'aucun import ne couvre (R-16i) se range sous 0, qu'aucun import ne porte
			$import = $entry['import'] ?? 0;
			$day = $entry['bookingDate'];

			$pendingBy[$import] ??= ['import' => $entry['import'], 'count' => 0, 'from' => $day, 'to' => $day];
			$pendingBy[$import]['count']++;
			$pendingBy[$import]['from'] = min($pendingBy[$import]['from'], $day);
			$pendingBy[$import]['to'] = max($pendingBy[$import]['to'], $day);

		}

		if($pendingBy === []) {
			return [];
		}

		foreach($this['result']['coveredBy'] as $covered) {

			if(isset($pendingBy[$covered['import']])) {
				$pendingBy[$covered['import']]['from'] = min($pendingBy[$covered['import']]['from'], $covered['from']);
				$pendingBy[$covered['import']]['to'] = max($pendingBy[$covered['import']]['to'], $covered['to']);
			}

		}

		return array_values($pendingBy);

	}

	public function getRefusedPeriod(): ?array {

		if(
			$this['status'] !== Import::REFUSED or
			in_array($this['refusal'], [Import::BALANCE, Import::TOTALS]) === FALSE
		) {
			return NULL;
		}

		return ['from' => $this['result']['from'], 'to' => $this['result']['to']];

	}

	public static function properties(\PropertyList $l): void {

		$l->property('account')
			->replaceCheck(function (BankAccount $eBankAccount): bool {

				return $eBankAccount->notEmpty();

			})
			->addAfterCheck('active', fn(BankAccount $eBankAccount): bool => BankAccount::model()
				->whereId($eBankAccount)
				->whereStatus(BankAccount::ACTIVE)
				->exists());

	}
}
?>
