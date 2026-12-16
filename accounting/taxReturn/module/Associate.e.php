<?php
namespace taxReturn;

class Associate extends AssociateElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptWrite(): bool {
		return ($this['isDeposited'] === FALSE);
	}

	public function isNatural(): bool {
		return $this['type'] === Associate::NATURAL;
	}

	public function getName(): string {

		if($this->isNatural()) {
			return $this['firstNames'].' '.($this['usageName'] ?? $this['lastName']);
		} else {
			return $this['legalName'];
		}

	}

	public static function properties(\PropertyList $l): void {

		foreach(['title', 'lastName', 'usageName', 'firstNames', 'birthDate', 'birthCity', 'birthCountry', 'youngFarmerAllowance'] as $property) {
			$l->property($property)->addAfterCast('type', fn(mixed &$value, \PropertyList $l) => $this->clearType($value, $l, Associate::NATURAL));
		}

		foreach(['legalCategory', 'legalName', 'siren'] as $property) {
			$l->property($property)->addAfterCast('type', fn(mixed &$value, \PropertyList $l) => $this->clearType($value, $l, Associate::LEGAL));
		}

		foreach(['title', 'lastName', 'firstNames', 'birthDate', 'birthCity', 'birthCountry'] as $property) {
			$l->property($property)->addAfterCheck('empty', fn(mixed $value, \PropertyList $l) => $this->checkRequired($value, $l, Associate::NATURAL));
		}

		foreach(['legalCategory', 'legalName'] as $property) {
			$l->property($property)->addAfterCheck('empty', fn(mixed $value, \PropertyList $l) => $this->checkRequired($value, $l, Associate::LEGAL));
		}

		// Les bornes que la DGFiP pose à la liasse (TdfcLib, DgfipLib), refusées dès la saisie : l'associé ne sert qu'à la liasse, et une valeur
		// enregistrée qui ne passe pas ne se découvrirait qu'au moment d'envoyer
		// La dénomination tient en une seule zone au cadre H de la 2065 bis (Form2065_2026Lib), même si le 2033-F la découpe en deux
		foreach(['usageName', 'legalName', 'birthCity', 'street2', 'city'] as $property) {
			$l->property($property)->addAfterCheck('tooLong', fn(?string $value) => (
				$value === NULL or
				TdfcLib::isTooLong($value, \company\DgfipLib::NAME_LENGTH) === FALSE
			));
		}

		// Le nom et les prénoms partent ensemble dans la même zone
		$l->property('firstNames')
			->addAfterCheck('tooLong', fn(?string $firstNames, \PropertyList $l) => (
				$firstNames === NULL or
				$l->isBuilt('lastName') === FALSE or
				TdfcLib::isTooLong($this['lastName'].' '.$firstNames, \company\DgfipLib::NAME_LENGTH) === FALSE
			));

		$l->property('street1')
			->addAfterCheck('tooLong', fn(string $street1) => TdfcLib::isTooLong(TdfcLib::getStreetParts($street1)[1], TdfcLib::STREET_NAME_LENGTH) === FALSE);

		$l->property('postcode')
			->addAfterCheck('france', fn(string $postcode, \PropertyList $l) => (
				$l->isBuilt('country') === FALSE or
				$this['country']->isFrance() === FALSE or
				preg_match(TdfcLib::POSTCODE_FRANCE, $postcode) === 1
			))
			->addAfterCheck('tooLong', fn(string $postcode) => TdfcLib::isTooLong($postcode, TdfcLib::POSTCODE_LENGTH) === FALSE);

		$l->property('birthDepartment')
			->addAfterCast('france', function(?string &$department, \PropertyList $l): bool {

				if(
					$l->isBuilt('birthCountry') === FALSE or
					$this['birthCountry']->empty() or
					$this['birthCountry']->isFrance() === FALSE
				) {
					$department = NULL;
				}

				return TRUE;

			});

		$l->property('birthCountry')
			->replaceCheck(function(\user\Country $eCountry): bool {
				return (
					$eCountry->empty() or
					\user\Country::model()->exists($eCountry)
				);
			});

		$l->property('thirdParty')
			->replaceCheck(function(\thirdParty\ThirdParty $eThirdParty): bool {
				return (
					$eThirdParty->empty() or
					\thirdParty\ThirdParty::model()->exists($eThirdParty)
				);
			});

		$l->property('country')
			->replaceCheck(function(\user\Country $eCountry): bool {
				return (
					$eCountry->notEmpty() and
					\user\Country::model()->exists($eCountry)
				);
			});

		$l->property('legalCategory')
			->replaceCheck(function(?int $legalCategory): bool {
				return (
					$legalCategory === NULL or
					in_array($legalCategory, AssociateLib::getLegalCategories(), TRUE)
				);
			});

		$l->property('siren')
			->addAfterCast('pad', function(?string &$siren): bool {

				if($siren !== NULL) {
					$siren = preg_replace('/\s+/', '', $siren);
				}

				return TRUE;

			})
			->addAfterCheck('key', fn(?string $siren) => (
				$siren === NULL or
				TaxReturnLib::checkSirenKey($siren)
			));

	}

	private function clearType(mixed &$value, \PropertyList $l, string $type): bool {

		if(
			$l->isBuilt('type') and
			$this['type'] !== $type
		) {
			$value = ($value instanceof \Element) ? new $value() : NULL;
		}

		return TRUE;

	}

	private function checkRequired(mixed $value, \PropertyList $l, string $type): bool {

		if(
			$l->isBuilt('type') === FALSE or
			$this['type'] !== $type
		) {
			return TRUE;
		}

		return ($value instanceof \Element) ? $value->notEmpty() : ($value !== NULL);

	}

}
?>
