<?php
namespace proof;

class Distinct extends DistinctElement {

	public static function properties(\PropertyList $l): void {

		$l->property('source')
			->addAfterCheck('nothing', function(string $source): bool {

				$this->expects(['proof']);

				return match($source) {
					Distinct::PROOF => $this['proof']['duplicateOf']->notEmpty(),
					Distinct::INVOICING => $this['proof']['invoicing']->notEmpty(),
				};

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
