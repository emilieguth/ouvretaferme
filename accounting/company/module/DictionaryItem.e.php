<?php
namespace company;

class DictionaryItem extends DictionaryItemElement {

	/** Les confiances d'une entrée de `ranking`. */
	const HIGH = 'high';
	const MEDIUM = 'medium';
	const LOW = 'low';

	const CONFIDENCES = [self::HIGH, self::MEDIUM, self::LOW];

	// Le parc porte les SIREN et les libellés de toutes les structures : il ne se lit que depuis
	// l'administration de Ouvretaferme, et ne s'écrit que par la réception, la file et l'équipe, jamais par
	// le geste d'une structure.
	public function canRead(): bool {

		return \user\ConnectionLib::isSuper();

	}

	// Sur un article tranché, la décision de l'équipe masque la nature du parc : c'est elle qui s'annule (R38)
	public function acceptRemove(): bool {

		$this->expects(['natureShared', 'natureDecided']);

		return ($this['natureShared'] !== NULL and $this['natureDecided'] === NULL);

	}

	public function acceptRestore(): bool {

		$this->expects(['natureRemoved']);

		return ($this['natureRemoved'] !== NULL);

	}

	// L'équipe tranche entre des réponses qui ne s'accordent pas (R32) : la liste des désaccords ne montre
	// pas un article classé pareil par tous, ni un article qu'une seule réponse a classé
	public function acceptDecide(): bool {

		$this->expects(['status']);

		return ($this['status'] === DictionaryItem::DISAGREED);

	}

	public static function properties(\PropertyList $l): void {

		// Une réponse vient du dehors : l'étape garde la base d'une nature hors de la liste, et un code retiré
		// de la liste refuse la réponse qui le porte. Chaque entrée nomme son fournisseur, une seule fois. Les
		// clés se comparent triées : MySQL range celles d'un objet json à son gré.
		$l->property('ranking')
			->addAfterCheck('list', function(?array $ranking): bool {

				if($ranking === NULL) {
					return FALSE;
				}

				$suppliers = [];

				foreach($ranking as $entry) {

					if(is_array($entry) === FALSE) {
						return FALSE;
					}

					$keys = array_keys($entry);
					sort($keys);

					if(
						$keys !== ['confidence', 'nature', 'supplier'] or
						is_string($entry['supplier']) === FALSE or
						$entry['supplier'] === '' or
						in_array($entry['supplier'], $suppliers, TRUE) or
						is_string($entry['nature']) === FALSE or
						NatureLib::exists($entry['nature']) === FALSE or
						in_array($entry['confidence'], DictionaryItem::CONFIDENCES, TRUE) === FALSE
					) {
						return FALSE;
					}

					$suppliers[] = $entry['supplier'];

				}

				return TRUE;

			});

		// La nature tranchée est l'une des réponses ou une autre de la liste (R34). Annuler ne passe pas
		// par ici (`DictionaryItemLib::undecide()`), donc une nature vide n'est jamais une décision.
		$l->property('natureDecided')
			->addAfterCheck('list', fn(?string $nature): bool => ($nature !== NULL and NatureLib::exists($nature)));

		// L'équipe retire la nature que la fiche lui montrait : une fiche restée ouverte pendant que le parc
		// changeait de nature ne retire pas la nouvelle sans l'avoir vue. Rétablir ne passe pas par ici
		// (`DictionaryItemLib::restore()`), donc une nature vide n'est jamais un retrait.
		$l->property('natureRemoved')
			->addAfterCheck('shared', function(?string $nature): bool {

				return ($nature !== NULL and $nature === $this['natureShared']);

			});

	}

}
?>
