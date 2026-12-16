<?php
namespace quotation;

class CommunityQuotation extends CommunityQuotationElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * La cotation que le réseau règle, et la saison qu'il lui donne.
	 *
	 * La cotation est relue ici et non castée depuis l'entrée : un identifiant se forge. Un réseau
	 * n'éteint que ce qui lui est proposé, les cotations générales et les siennes, jamais la
	 * cotation d'un autre réseau. Il ne donne une saison qu'à une cotation générale : la sienne se
	 * règle sur la cotation elle-même (`Quotation::canWrite()`).
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('quotation')
			->addAfterCheck('active', function(Quotation $eQuotation): bool {

				$eStructureCommunity = $this['community'];

				return Quotation::model()
					->select(['id', 'community', 'sector', 'seasonMonths'])
					->whereId($eQuotation)
					->whereStatus(Quotation::ACTIVE)
					->or(
						fn() => $this->whereCommunity(NULL),
						fn() => $this->whereCommunity($eStructureCommunity)
					)
					->get($eQuotation);

			})
			->addAfterCheck('sector', function(Quotation $eQuotation): bool {

				return $this->acceptSector($eQuotation);

			});

		$l->property('seasonMonths')
			->replaceCast(function(mixed &$value): bool {

				// Un envoi sans le champ est refusé : l'écrire retirerait la saison du réseau, ce que
				// fait le retour à la saison générale cochée telle quelle (`CommunityQuotationLib::setSeason()`).
				return Quotation::castSeasonMonths($value);

			})
			->addAfterCheck('empty', function(array $months): bool {

				return ($months !== []);

			})
			->addAfterCheck('general', function(array $months, \PropertyList $l): bool {

				// La cotation refusée plus haut a déjà son message.
				if($l->isBuilt('quotation') === FALSE) {
					return TRUE;
				}

				return $this['quotation']['community']->empty();

			});

	}

	/**
	 * Rallumer une cotation que le réseau a éteinte, ce qui ne se fait pas dans une filière qu'il a
	 * désactivée : l'interrupteur y est grisé.
	 */
	public function acceptActivate(): bool {

		$this->expects(['community', 'quotation' => ['sector']]);

		return $this->acceptSector($this['quotation']);

	}

	private function acceptSector(Quotation $eQuotation): bool {

		return CommunitySectorExclusion::model()
			->whereCommunity($this['community'])
			->whereSector($eQuotation['sector'])
			->exists() === FALSE;

	}

}
?>
