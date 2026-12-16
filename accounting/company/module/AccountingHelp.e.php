<?php
namespace company;

class AccountingHelp extends AccountingHelpElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptCreate(): bool {

		$eStructure = \structure\Structure::getConnected();

		return (
			$eStructure->acceptRealService() and
			$eStructure->acceptFeature(\structure\Structure::FEATURE_ACCOUNTING_HELP)
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('softwareOther')
			->addAfterCast('other', function(?string &$softwareOther, \PropertyList $l): bool {

				if($l->isBuilt('software') and $this['software'] !== AccountingHelp::OTHER) {
					$softwareOther = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('required', function(?string $softwareOther, \PropertyList $l): bool {

				return ($l->isBuilt('software') === FALSE or $this['software'] !== AccountingHelp::OTHER or $softwareOther !== NULL);

			});

	}

}
?>