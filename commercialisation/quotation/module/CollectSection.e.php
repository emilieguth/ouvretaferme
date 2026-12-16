<?php
namespace quotation;

class CollectSection extends CollectSectionElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * Le sous-groupe est relu sur le réseau de la collecte et non casté depuis l'entrée : un
	 * identifiant se forge, et les sous-groupes d'un autre groupe rangent d'autres fermes.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('section')
			->addAfterCheck('owned', function(\structure\Section $eSection): bool {

				return \structure\Section::model()
					->select(['id', 'name', 'users', 'status'])
					->whereId($eSection)
					->whereStructure($this['collect']['community'])
					->get($eSection);

			});

	}

}
?>
