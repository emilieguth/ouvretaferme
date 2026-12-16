<?php
namespace journal;

class JournalCode extends JournalCodeElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function isCustom(): bool {

		return $this['isCustom'];

	}
	public function canUpdate(): bool {

		return TRUE;

	}

	/**
	 * isBilan et isReversable disent ce que le journal fait à la clôture et à l'ouverture, pas à
	 * quoi il ressemble : le premier désigne les écritures de bilan, le second fait contrepasser
	 * les écritures à l'ouverture de l'exercice suivant.
	 *
	 * Sur les journaux du plan, ce comportement est celui du produit et n'a pas à se régler. Rendre
	 * le journal de stock extournable ramènerait chaque stock à sa valeur de l'année précédente au
	 * 1er janvier — c'est précisément le défaut qu'a corrigé la migration do76.
	 */
	public function acceptUpdateNature(): bool {

		return $this->isCustom();

	}

	public function acceptDelete(): bool {

		return $this['isCustom'] === TRUE and Operation::model()->whereJournalCode($this)->count() === 0;

	}

	public static function properties(\PropertyList $l): void {

		// La règle d'acceptUpdateNature() vit ici et non dans la page, pour valoir aussi sous une clé
		// d'API et sur la modification rapide : un corps qui renvoie la valeur en place passe, celui
		// qui la change sur un journal du plan est refusé. Un journal neuf est personnalisé.
		foreach(['isReversable', 'isBilan'] as $property) {

			$l->property($property)
				->addAfterCheck('custom', function(bool $value) use($property): bool {

					if($this->exists() === FALSE) {
						return TRUE;
					}

					return (
						$this->acceptUpdateNature() or
						$value === $this[$property]
					);

				});

		}

		// Le code et le nom du journal sont les deux premières zones de chaque ligne du FEC
		$l->property('name')
			->addAfterCheck('fec', function(string $name): bool {

				return \financialYear\FecLib::acceptLabel($name);

			});

		$l->property('code')
			->addAfterCheck('fec', function(string $code): bool {

				return \financialYear\FecLib::acceptLabel($code);

			})
			->addAfterCheck('duplicate', function(string $code): bool {

				return (JournalCode::model()
					->whereCode($code)
					->count() === 0);

			});

	}

}
?>
