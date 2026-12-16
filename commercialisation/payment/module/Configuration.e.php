<?php
namespace payment;

class Configuration extends ConfigurationElement {

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	/**
	 * L'interrupteur de chaque onglet poste `cardPartner`, et à côté `partner`, le prestataire de l'onglet. Ce que
	 * `build()` ne peut pas savoir, c'est l'état des prestataires au moment du geste : un prestataire qui n'encaisse
	 * pas ne se choisit pas, « Non » ne se pose pas sur un prestataire seul relié, et « Non » ne coupe que le
	 * prestataire qui encaisse, pour qu'une page restée ouverte, ou un second administrateur, ne coupe pas depuis
	 * l'onglet de Stripe ce que SumUp encaisse.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('cardPartner')
			->addAfterCheck('notPayable', function(?string $cardPartner): bool {

				$this->expects(['structure']);

				return (
					in_array($cardPartner, [Configuration::STRIPE, Configuration::SUMUP], TRUE) === FALSE or
					ConfigurationLib::isPayable($this['structure'], $cardPartner)
				);

			})
			->addAfterCheck('onlyPartner', function(?string $cardPartner): bool {

				$this->expects(['structure']);

				return (
					$cardPartner !== Configuration::NONE or
					ConfigurationLib::hasChoice($this['structure'])
				);

			})
			->addAfterCheck('notEffective', function(?string $cardPartner, \PropertyList $l): bool {

				$this->expects(['structure']);

				if($cardPartner !== Configuration::NONE) {
					return TRUE;
				}

				// Personne n'encaisse : il n'y a rien à couper, et un NONE enregistré empêcherait le prestataire reconnecté d'encaisser
				$cardPartnerEffective = ConfigurationLib::getCardPartner($this['structure']);

				return (
					$cardPartnerEffective !== NULL and
					($l->input['partner'] ?? NULL) === $cardPartnerEffective
				);

			});

	}

}
?>
