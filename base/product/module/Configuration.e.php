<?php
namespace product;

class Configuration extends ConfigurationElement {

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	/**
	 * La base de saisie des prix pro n'a de sens que pour une structure qui facture la TVA, dans un pays
	 * dont le logiciel connaît les taux : c'est la règle du choix des taux par défaut des ventes.
	 */
	public function acceptUpdateProPriceInput(): bool {

		return (
			$this['structure']->acceptVat() and
			$this['structure']->isCountryVatAllowed() and
			$this['structure']->hasVat()
		);

	}

	/**
	 * La base dans laquelle un formulaire poste ses prix pro, pseudo-propriété des éléments qui en portent
	 * (`Product.proPriceInput`, `Grid.priceInput`…). Elle ne se construit que postée : un appelant qui ne la
	 * connaît pas, l'API ou un import, poste des prix hors taxes. Chaque prix lit ensuite la valeur posée,
	 * jamais le réglage seul.
	 */
	public static function propertyPriceInput(\PropertyList $l, string $property): void {

		$l->property($property)
			->addBeforeCast('absent', function(mixed $value): bool {

				if($value === NULL) {
					throw new \PropertySkip();
				}

				return TRUE;

			})
			->replaceCheck(fn(mixed $value): bool => in_array($value, [Configuration::INCLUDING, Configuration::EXCLUDING], TRUE))
			->replaceSet(function(string $value) use($property): void {
				$this[$property] = $value;
			});

	}

	/**
	 * Les prix pro se saisissent-ils toutes taxes comprises. Seul prédicat du lot : les champs de prix pro
	 * l'interrogent par la méthode de leur élément, pour afficher comme pour convertir. Une structure sans
	 * TVA n'a pas de toutes taxes comprises, quel que soit le réglage qu'elle a laissé.
	 */
	public function isProPriceIncluding(): bool {

		$this->expects(['structure', 'proPriceInput']);

		return (
			$this['proPriceInput'] === Configuration::INCLUDING and
			$this['structure']->hasVat()
		);

	}

}
?>
