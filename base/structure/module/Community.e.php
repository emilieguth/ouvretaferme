<?php
namespace structure;

class Community extends CommunityElement {

	public function canRead(): bool {
		return TRUE;
	}

	public static function properties(\PropertyList $l): void {

		$l->property('fqn')
			->addAfterCast('lowercase', function(?string &$fqn, \PropertyList $l) {

				if($l->for === 'update') {
					$this['oldFqn'] = $this['fqn'];
				}

				// La colonne est en ascii_bin : sans cette normalisation, deux adresses qui ne
				// diffèrent que par la casse cohabitent en base et se confondent dans une URL.
				if($fqn !== NULL) {
					$fqn = strtolower($fqn);
				}

			})
			// Le filtre du type fqn laisse passer les points et un tiret en tête.
			->addAfterCheck('format', fn(string $fqn): bool => isFqn($fqn))
			->addAfterCheck('reserved', fn(string $fqn): bool => in_array($fqn, RESERVED_FQN) === FALSE)
			->addAfterCheck('duplicate', fn(string $fqn): bool => CommunityLib::isFqnTaken($fqn, $this['structure']) === FALSE);

		// Les deux facteurs du filtre par ratio s'allument et s'éteignent ensemble. La case
		// de l'écran le dit, mais l'API n'a pas de case : la règle se tient ici, où le web
		// et l'API passent tous les deux.
		$l->property('quotationRatioHigh')
			->addAfterCheck('paired', function(?float $ratio, \PropertyList $l): bool {

				return (($ratio === NULL) === self::isRatioEmpty($this, $l, 'quotationRatioLow'));

			});

		$l->property('quotationRatioLow')
			->addAfterCheck('paired', function(?float $ratio, \PropertyList $l): bool {

				// Les deux facteurs construits ensemble, l'étape de quotationRatioHigh a déjà jugé
				// la paire dans les deux sens : la rejouer ici lèverait deux fois le même refus.
				// Ne reste que l'entrée partielle, qui n'atteint pas l'autre étape.
				if($l->hasProperty('quotationRatioHigh')) {
					return TRUE;
				}

				return (($ratio === NULL) === ($this['quotationRatioHigh'] === NULL));

			});

		$l->property('quotationRegion')
			->replaceCheck(fn(?string $region): bool => ($region === NULL or StructureLib::acceptQuotationRegion($region)));

		// Le type json convertit déjà tout ce qui est posté en liste, la valeur absente comprise, qui
		// devient la liste vide. Reste à refuser ce qui n'est pas un code : une valeur imbriquée ou
		// un nombre, qu'une clé de tableau PHP confondrait avec le code écrit en chaîne.
		$l->property('departments')
			->addAfterCheck('unknown', function(array &$departments): bool {

				foreach($departments as $department) {

					if(
						is_string($department) === FALSE or
						array_key_exists($department, SchoolLib::DEPARTMENTS) === FALSE
					) {
						return FALSE;
					}

				}

				// Une fois chacun, dans l'ordre de la liste, celui où les départements se proposent à la saisie,
				// que reprennent le profil et le menu de l'outil des aides.
				$departments = array_values(array_filter(
					array_map(strval(...), array_keys(SchoolLib::DEPARTMENTS)),
					fn(string $department): bool => in_array($department, $departments, TRUE)
				));

				return TRUE;

			});

		$l->property('learningVat')
			->replaceCheck(fn(?int $vat): bool => ($vat === NULL or self::isLearningVat($this['structure'], $vat)));

	}

	/**
	 * La structure dont le pays s'applique aux places d'un réseau, pour leur grille de TVA comme pour
	 * la fiche client de leur vente. Un groupe ne déclare pas de pays légal, que seul un producteur
	 * saisit : ses places se rattachent alors à la France, où se tiennent les formations des réseaux
	 * et dont VIVEA est un fonds.
	 */
	public static function getLearningStructure(Structure $eStructure): Structure {

		if($eStructure['legalCountry']->notEmpty()) {
			return $eStructure;
		}

		$eStructureLearning = clone $eStructure;
		$eStructureLearning['legalCountry'] = new \user\Country(['id' => \user\UserSetting::FR]);

		return $eStructureLearning;

	}

	/**
	 * Un taux qu'un réseau peut donner à ses places : une clé de la grille de son pays, à un taux
	 * connu et non nul. Le 0 % ne se choisit pas, la place sans taux l'étant déjà, exonérée.
	 */
	public static function isLearningVat(Structure $eStructure, int $vat): bool {

		$vatRates = \product\ProductSetting::getVatRates(self::getLearningStructure($eStructure));

		return (
			array_key_exists($vat, $vatRates) and
			$vatRates[$vat] > 0
		);

	}

	/**
	 * Le facteur opposé est-il vide, dans cette entrée ou sur l'élément ?
	 *
	 * Lu dans l'entrée dès que l'opposé est du build : build() construit les propriétés
	 * en série, et l'opposé n'est pas encore posé quand la chaîne de sa jumelle s'achève
	 * — sur l'élément, un couple complet posté sur un groupe qui n'en portait aucun
	 * serait refusé, et le filtre ne pourrait jamais s'allumer. Une chaîne vide y vaut
	 * absent : le cast n'a pas tourné sur cette clé-là.
	 */
	private static function isRatioEmpty(Community $eCommunity, \PropertyList $l, string $property): bool {

		if($l->hasProperty($property) === FALSE) {
			return ($eCommunity[$property] === NULL);
		}

		return (($l->input[$property] ?? '') === '');

	}

}
?>
