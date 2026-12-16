<?php
namespace taxReturn;

class Subsidiary extends SubsidiaryElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptWrite(): bool {
		return ($this['isDeposited'] === FALSE);
	}

	public static function properties(\PropertyList $l): void {

		$l->property('siren')
			->addAfterCast('pad', function(?string &$siren): bool {

				if($siren !== NULL) {
					$siren = preg_replace('/\s+/', '', $siren);
				}

				return TRUE;

			})
			->addAfterCheck('key', fn(string $siren) => TaxReturnLib::checkSirenKey($siren));

		$l->property('country')
			->replaceCheck(function(\user\Country $eCountry): bool {
				return (
					$eCountry->notEmpty() and
					\user\Country::model()->exists($eCountry)
				);
			});

		$l->property('legalCategory')
			->replaceCheck(fn(?int $legalCategory) => in_array($legalCategory, AssociateLib::getLegalCategories(), TRUE));

	}

}
?>
