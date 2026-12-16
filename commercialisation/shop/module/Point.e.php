<?php
namespace shop;

class Point extends PointElement {

	public function isActive(): bool {

		return ($this['status'] === Point::ACTIVE);

	}

	/**
	 * La ville du point (`place`) se lit déjà dans son adresse libre, que la structure écrit souvent
	 * avec son code postal et sa ville : une ligne qui les met bout à bout l'écrirait deux fois. La
	 * ville se cherche comme un mot entier, sans casse, pour que « Lyon » ne se trouve pas dans
	 * « Lyonnais ». La comparaison reste textuelle : « Lyon 1er » contre « Lyon » se lit encore deux
	 * fois, et une rue qui porte le nom de la ville la fait taire.
	 */
	public function hasPlaceInAddress(): bool {

		$this->expects(['address', 'place']);

		if($this['address'] === NULL or $this['place'] === NULL) {
			return FALSE;
		}

		return (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($this['place'], '/').'(?![\p{L}\p{N}])/iu', $this['address']) === 1);

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	/**
	 * Un point sur place n'a pas de mode de livraison, une livraison à domicile en a forcément un :
	 * c'est l'état du point et non un droit, et les deux socles l'interrogent d'office. Le couple est
	 * posé avant la construction, PointLib::getPropertiesCreate() s'en servant pour décider des
	 * champs attendus, et ModuleApi::create() appelle acceptCreate() avant de les demander.
	 */
	public function acceptCreate(): bool {

		$this->expects(['type', 'mode', 'structure' => ['type']]);

		return (
			PointLib::acceptTypeAndMode($this['type'], $this['mode']) and
			($this['type'] === Point::PLACE or $this['structure']->isAmap() === FALSE)
		);

	}

	/**
	 * Un point où des distributions à venir se retirent ne se supprime pas. La règle est un `accept*` et
	 * non une garde de Lib pour que l'écran la connaisse **avant** le geste — l'entrée « Supprimer »
	 * garde sa place et dit pourquoi — et parce que `ModuleApi` n'appelle que les `accept*`.
	 *
	 * Le compte se lit ici et non sur une propriété posée : au geste, l'élément vient de son id et rien
	 * n'a été posé dessus. La question ne se pose qu'aux AMAP, seules à porter des distributions.
	 */
	public function acceptDelete(): bool {

		$this->expects(['structure' => ['type']]);

		return (
			$this['structure']->isAmap() === FALSE or
			\amap\DistributionLib::countUpcomingByPoint($this) === 0
		);

	}

	public function acceptSlot(): bool {

		$this->expects(['type', 'structure' => ['type']]);

		return (
			$this['type'] === Point::PLACE and
			$this['structure']->isAmap()
		);

	}

	public function acceptOptions(): bool {

		$this->expects(['structure' => ['type']]);

		return ($this['structure']->isAmap() === FALSE);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('name')
			->addAfterCheck('notNull', function(?string $name) {
				return ($name !== NULL);
			});

		$l->property('place')
			->addAfterCheck('notNull', function(?string $place) {
				return ($place !== NULL);
			});

		$l->property('address')
			->addAfterCheck('notNull', function(?string $address) {
				return ($address !== NULL);
			});

		$l->property('zone')
			->addAfterCheck('notNull', function(?string $zone) {
				return ($zone !== NULL);
			});

		// skipIfInvalid() avant expectsBuilt() : un début refusé par le schéma n'est pas construit,
		// et expectsBuilt() ajouterait sinon un refus au nom de slotEnd à celui de slotStart.
		$l->property('slotEnd')
			->addAfterCheck('paired', function(?string $slotEnd, \PropertyList $l): bool {

				$l->skipIfInvalid('slotStart');
				$l->expectsBuilt('slotStart');

				return (($this['slotStart'] === NULL) === ($slotEnd === NULL));

			})
			// Ne tourne qu'après un `paired` accepté : build() quitte la chaîne au premier refus comme
			// au premier saut, donc slotStart est ici valide et construit.
			->addAfterCheck('consistency', function(?string $slotEnd): bool {

				// Le schéma `time` admet HH:MM et HH:MM:SS, qui ne se comparent pas en chaîne.
				return (
					$slotEnd === NULL or
					substr($slotEnd, 0, 5) > substr($this['slotStart'], 0, 5)
				);

			});

		// Comme sur la boutique (Shop::properties()) ; NULL hérite de la boutique, qui porte le même refus
		$l->property('paymentCard')
			->addAfterCheck('cardPartnerNone', function(?bool $paymentCard): bool {

				$this->expects(['structure']);

				return (
					$paymentCard !== TRUE or
					\payment\ConfigurationLib::isCardPartnerNone($this['structure']) === FALSE
				);

			});

		$l->property('payment')
			->replaceCheck(function() {

				$this->expects(['paymentCard', 'paymentOffline', 'paymentTransfer', 'paymentWallet']);

				return (
					$this['paymentCard'] !== FALSE or
					$this['paymentOffline'] !== FALSE or
					$this['paymentTransfer'] !== FALSE or
					($this['structure']->conf(\structure\Feature::class)['hasWallet'] and $this['paymentWallet'] !== FALSE)
				);

			});

	}

	public function build(array $properties, array $input, \PropertyList $l = new \PropertyList()): void {

		if(array_intersect($properties, ['paymentCard', 'paymentOffline', 'paymentTransfer', 'paymentWallet'])) {
			$properties[] = 'payment';
		}

		parent::build($properties, $input, $l);

	}

}
?>
