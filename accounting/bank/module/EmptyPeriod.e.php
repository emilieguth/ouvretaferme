<?php
namespace bank;

class EmptyPeriod extends EmptyPeriodElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'createdBy' => ['firstName', 'lastName'],
		];

	}

	public static function properties(\PropertyList $l): void {

		$l->property('endDate')
			->addAfterCheck('gap', function(string $endDate, \PropertyList $l): bool {

				if($l->isBuilt('account') === FALSE or $l->isBuilt('startDate') === FALSE) {
					return FALSE;
				}

				return array_any(
					ImportLib::getGapsByAccount($this['account'], $this),
					fn(array $gap) => $gap['from'] === $this['startDate'] and $gap['to'] === $endDate and $gap['declarable']
				);

			});

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

}
?>
