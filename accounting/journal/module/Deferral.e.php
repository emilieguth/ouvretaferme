<?php
namespace journal;

/**
 * La mémoire d'une charge ou d'un produit constaté d'avance passé par la clôture (lot 7 de l'étude
 * de l'engagement) : ce que la clôture suivante relit pour reporter encore la part qui la déborde.
 *
 * Une ligne par compte reporté, sur l'écriture qui porte la charge ou le produit : la ligne de
 * charge ou de produit du groupe que la clôture a passé pour une pièce, l'écriture d'origine choisie
 * pour une ligne saisie à la main, de la classe de son type. La période est celle de la pièce, le
 * montant la part reportée. Une souscription d'abonnement n'a pas de période : son report est daté du
 * lendemain de la clôture (`financialYear\ClosingDeferralLib::SOURCE_PASS`).
 * Les lignes d'un exercice naissent et disparaissent avec le groupe de sa clôture.
 */
class Deferral extends DeferralElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Un report part avec l'écriture de clôture qui le porte, quand le point remplace ou retire son
	 * groupe. Posé sur une écriture d'origine, il ne part pas avec elle : le groupe de la clôture
	 * l'a déjà reporté, et c'est par la clôture que l'écriture se corrige.
	 */
	public function acceptDelete(): bool {

		$this->expects(['operation']);

		return $this['operation']->isWrittenByClosing();

	}

	public static function getSelection(): array {

		return parent::getSelection() + [
			'financialYear' => ['startDate', 'endDate', 'status'],
			'operation' => ['accountLabel', 'thirdParty' => ['name'], 'description', 'document', 'documentDate', 'date', 'amount', 'type', 'hash'],
		];

	}

	public static function properties(\PropertyList $l): void {

		$l->property('financialYear')
			->replaceCheck(function(\financialYear\FinancialYear &$eFinancialYear): bool {

				if($eFinancialYear->empty()) {
					return FALSE;
				}

				$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

				return $eFinancialYear->isClosed() === FALSE;

			});

		$l->property('operation')
			->addAfterCheck('deferrable', function(Operation &$eOperation, \PropertyList $l): bool {

				if($l->isInvalid(['financialYear'])) {
					return TRUE;
				}

				if($eOperation->empty()) {
					return FALSE;
				}

				$eOperation = OperationLib::getById($eOperation['id']);

				if($eOperation->empty()) {
					return FALSE;
				}

				$isClass = match($this['type']) {
					Deferral::CHARGE => \account\AccountLabelLib::isChargeClass($eOperation['accountLabel']),
					Deferral::PRODUCT => \account\AccountLabelLib::isProductClass($eOperation['accountLabel']),
				};

				// Parmi les écritures de la clôture, seule la ligne du groupe du point porte un report,
				// la mémoire d'une pièce : une écriture d'un autre point se contre-passe déjà entière.
				$isOrigin = ($eOperation->isWrittenByClosing() === FALSE or mb_substr($eOperation['hash'], -1) === JournalSetting::HASH_LETTER_DEFERRAL);

				return (
					$isClass and
					$isOrigin and
					\financialYear\FinancialYearLib::isDateInFinancialYear($eOperation['date'], $this['financialYear'])
				);

			});

		$l->property('endDate')
			->addAfterCheck('valid', function(?string $date, \PropertyList $l): bool {

				if($l->isInvalid(['financialYear'])) {
					return TRUE;
				}

				return $date > $this['financialYear']['endDate'];

			})
			->addAfterCheck('after', function(?string $date, \PropertyList $l): bool {

				if($l->isInvalid(['startDate'])) {
					return TRUE;
				}

				return $date >= $this['startDate'];

			});

		// La part peut être le montant entier de l'écriture : une pièce qui appartient toute à
		// l'exercice suivant se reporte entière, et la ligne du groupe passé porte exactement la part.
		$l->property('amount')
			->addAfterCheck('operation', function(?float $amount, \PropertyList $l): bool {

				if($l->isInvalid(['operation'])) {
					return TRUE;
				}

				return $amount <= $this['operation']['amount'];

			});

	}
}
?>
