<?php
namespace quotation;

class Quotation extends QuotationElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * Seul le groupe qui a ajouté une cotation la modifie : le référentiel de base se lit et ne se
	 * règle pas, même pour un seul groupe.
	 */
	public function canWrite(): bool {

		$this->expects(['community']);

		return (
			$this['community']->notEmpty() and
			$this['community']->canManage()
		);

	}

	/**
	 * `community` est testée la première parce que `assertUpdate()` pose cette question avant celle
	 * du droit : une cotation de base s'arrête là, sans structure à interroger.
	 */
	public function acceptUpdate(): bool {

		$this->expects(['community', 'status']);

		return (
			$this['community']->notEmpty() and
			$this['status'] === Quotation::ACTIVE and
			$this['community']->acceptGroupQuotation()
		);

	}

	/**
	 * Le nom sous lequel la grille range la cotation : son espèce, sinon son nom.
	 */
	public function getSortName(): string {

		$this->expects(['plant', 'name']);

		return $this['plant']->empty() ? $this['name'] : $this['plant']['name'];

	}

	/**
	 * Les plages de la saison, chacune `[premier mois, dernier mois]`, dans l'ordre de l'année. Une
	 * plage qui passe l'hiver se lit d'un seul tenant, de septembre à mars, et non coupée en
	 * décembre : elle commence au mois qui suit un mois hors saison. Douze mois n'en ont aucun, et
	 * font une seule plage de janvier à décembre.
	 */
	public function getSeasonRanges(): array {

		$this->expects(['seasonMonths']);

		$months = $this['seasonMonths'];

		if(count($months) === 12) {
			return [[1, 12]];
		}

		$ranges = [];

		foreach($months as $month) {

			// Le mois d'avant, décembre pour janvier : en saison, la plage a commencé plus tôt.
			if(in_array(($month + 10) % 12 + 1, $months, TRUE)) {
				continue;
			}

			$last = $month;

			while(in_array($last % 12 + 1, $months, TRUE)) {
				$last = $last % 12 + 1;
			}

			$ranges[] = [$month, $last];

		}

		return $ranges;

	}

	/**
	 * Les mois postés par le champ de la saison, en entiers rangés sans doublon. La valeur vide que pose
	 * `DesignUi::getMonthsField()` pour un champ sans mois coché s'écarte. La saison d'une cotation et
	 * celle qu'un réseau donne à une cotation générale (`CommunityQuotation`) se lisent de la même façon.
	 */
	public static function castSeasonMonths(mixed &$value): bool {

		if(is_array($value) === FALSE) {
			return FALSE;
		}

		$months = [];

		foreach($value as $month) {

			if($month === '') {
				continue;
			}

			if(\Filter::check('int', $month) === FALSE or (int)$month < 1 or (int)$month > 12) {
				return FALSE;
			}

			$months[(int)$month] = (int)$month;

		}

		ksort($months);

		$value = array_values($months);

		return TRUE;

	}

	/**
	 * Les contraintes que le schéma ne peut pas dire.
	 *
	 * Elles vivent ici et non dans le Lib appelant : build() est le point de
	 * passage unique de la validation, et l'API l'emprunte aussi. Une vérification
	 * posée après build() ne protégerait que le web.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('sector')
			->addAfterCheck('owned', function(Sector $eSector): bool {

				// La filière est relue et non castée depuis l'entrée : la colonne n'est plus
				// un enum que MySQL contrôle mais un entier qui accepte n'importe quel
				// nombre, y compris la filière d'un autre groupe. Une cotation se range dans
				// une filière de Ouvretaferme ou dans une filière de son propre groupe, et
				// une filière que le groupe a désactivée ne se propose plus.
				$cSector = SectorLib::getByCommunity($this['community']);

				return $cSector->offsetExists($eSector['id']);

			});

		$l->property('unit')
			->addAfterCheck('community', function(\product\Unit $eUnit): bool {

				// Une cotation de groupe ne se compte qu'en pièce, botte ou kilo, et
				// seulement sur l'unité de référence : product\Unit est clonée par
				// structure, un identifiant forgé désignerait sinon la copie d'une autre.
				if($this['community']->empty()) {
					return TRUE;
				}

				return \product\Unit::model()
					->whereStructure(NULL)
					->whereFqn('IN', CommunityLib::UNITS)
					->exists($eUnit);

			});

		$l->property('seasonMonths')
			->replaceCast(function(mixed &$value): bool {

				// Des entiers et non les chaînes postées (`castSeasonMonths()`) : les lecteurs de la
				// saison comparent le mois courant en strict (`in_array(..., TRUE)`). À l'ajout, un
				// champ absent de l'entrée laisse l'année entière posée par
				// `CommunityLib::createQuotation()`. Sur une cotation existante, un champ absent est
				// refusé : l'écrire viderait une saison qui en a déjà une.
				if($value === NULL and $this->exists() === FALSE) {
					throw new \PropertySkip();
				}

				return self::castSeasonMonths($value);

			})
			->addAfterCheck('empty', function(array $months): bool {

				// Une saison sans mois ne se demanderait jamais dans la réponse à une collecte, alors
				// que la saison des paniers la lit comme toute l'année : on la refuse plutôt que de
				// laisser deux lectures contraires.
				return ($months !== []);

			});

		$l->property('plant')
			->replaceCheck(function(\reference\Plant $ePlant): bool {

				// L'espèce est facultative, mais quand elle est là elle doit venir du
				// référentiel, celui que propose le champ : un POST forgé y mettrait
				// sinon l'id d'une espèce qui n'existe pas.
				if($ePlant->empty()) {
					return TRUE;
				}

				return \reference\Plant::model()
					->exists($ePlant);

			});

		// Le doublon se juge sur la cotation telle qu'elle sera écrite, à l'ajout comme au
		// renommage ou au changement d'espèce : les deux listes construisent le nom après la
		// filière, l'unité et l'espèce, les autres colonnes de la clé unique. Une de ces trois
		// refusée plus haut a déjà son message, et le doublon ne se juge pas sur une valeur
		// qui ne sera pas écrite.
		$isIdentityBuilt = function(\PropertyList $l): bool {

			foreach(['sector', 'unit', 'plant'] as $property) {
				if($l->hasProperty($property) and $l->isBuilt($property) === FALSE) {
					return FALSE;
				}
			}

			return TRUE;

		};

		$l->property('name')
			->addAfterCheck('duplicate', function(string $name, \PropertyList $l) use($isIdentityBuilt): bool {

				if($isIdentityBuilt($l) === FALSE) {
					return TRUE;
				}

				$eQuotationDuplicate = CommunityLib::getQuotationDuplicate($this, $name);

				return ($eQuotationDuplicate->empty() or $eQuotationDuplicate['status'] !== Quotation::ACTIVE);

			})
			->addAfterCheck('duplicateInactive', function(string $name, \PropertyList $l) use($isIdentityBuilt): bool {

				if($isIdentityBuilt($l) === FALSE) {
					return TRUE;
				}

				$eQuotationDuplicate = CommunityLib::getQuotationDuplicate($this, $name);

				return ($eQuotationDuplicate->empty() or $eQuotationDuplicate['status'] !== Quotation::INACTIVE);

			});

	}

}
?>
