<?php
namespace quotation;

class CollectSector extends CollectSectorElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * Une collecte ne porte que des filières que le réseau propose : les six partagées et les
	 * siennes, jamais celles d'un autre groupe ni celles qu'il a masquées.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('sector')
			->addAfterCheck('owned', function(Sector $eSector): bool {

				$eStructureCommunity = $this['collect']['community'];

				$found = Sector::model()
					->select(['id', 'name', 'position'])
					->whereId($eSector)
					->or(
						fn() => $this->whereCommunity(NULL),
						fn() => $this->whereCommunity($eStructureCommunity)
					)
					->get($eSector);

				if($found === FALSE) {
					return FALSE;
				}

				return CommunitySectorExclusion::model()
					->whereCommunity($eStructureCommunity)
					->whereSector($eSector)
					->exists() === FALSE;

			});

	}

}
?>
