<?php
namespace mail;

class HeaderUi {

	public static function getMailing(\structure\Structure $eStructure, int $level = 1, bool $create = TRUE): string {

		return \main\DesignUi::getPageHeader(
			s("E-mailing"),
			level: $level,
			tools: '<a '.attr('onclick', 'Lime.Search.toggle("#contact-search")').' class="btn btn-only-icon btn-outline-secondary">'.\Asset::icon('search').'</a>',
			create: ($create and new \mail\Contact(['structure' => $eStructure])->canCreate())
				? \main\DesignUi::getCreateButton('/mail/contact:createCollection?structure='.$eStructure['id'], s("Nouveaux contacts"))
				: ''
		);

	}

	/**
	 * Les `.tab-item` des contacts et des campagnes : la vue les pose dans la bande d'un collectif
	 * (`mainTabs`), et dans `getPageTabs()` sous le gabarit d'une ferme.
	 */
	public static function getMailingTabs(\structure\Structure $eStructure, array $counts, string $selectedView): string {

		$tabs = '';

		$categories = self::getMailingCategories();

		foreach($counts as $key => $count) {
			$tabs .= '<a href="'.\structure\StructureUi::urlCommunicationsMailing($eStructure, $key).'" class="tab-item '.($key === $selectedView ? 'selected' : '').'">';
				$tabs .= $categories[$key];
				$tabs .= ' '.\main\DesignUi::getCounter($count, 'solid');
			$tabs .= '</a>';
		}

		return $tabs;

	}

	public static function getMailingCategories(): array {

		return [
			\structure\Member::CONTACT => s("Contacts"),
			\structure\Member::CAMPAIGN => s("Campagnes"),
		];

	}
	
}
?>
