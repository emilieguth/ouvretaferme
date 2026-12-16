<?php
namespace website;

class Website extends WebsiteElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			// `status` pour le widget d'adhésion, qui se tait sur une AMAP fermée (`amap\WidgetUi::getMembership()`).
			'structure' => ['legalEmail', 'type', 'status'],
			'customDesign' => \reference\WebsiteDesign::getSelection(),
			// L'annuaire vit dans la base commune, le site dans celle de sa structure : aucune jointure ne les relie.
			'eWebsiteDomain' => fn(Website $e) => \reference\WebsiteDomainLib::getByStructure($e['structure']),
		];

	}

	public function canRead(): bool {

		$this->expects(['structure', 'eWebsiteDomain' => ['status']]);
		return ($this['eWebsiteDomain']['status'] === \reference\WebsiteDomain::ACTIVE or $this->canWrite());

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canCommunication();

	}

	/**
	 * Les mots du texte d'un contenu rédigé, balises écartées. Un mot porte ses lettres et ses chiffres, et reste un
	 * seul mot à travers une apostrophe ou un trait d'union (« aujourd'hui », « porte-monnaie »).
	 */
	public static function countWords(string $content): int {

		$text = html_entity_decode(strip_tags(str_replace('<', ' <', $content)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

		return preg_match_all('/[\p{L}\p{N}]+(?:[\'’-][\p{L}\p{N}]+)*/u', $text);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('footer')
			->replaceCast(function(mixed &$value): bool {
				Website::model()->cast('footer', $value);
				$value = new \editor\XmlLib()->fromHtml($value, ['acceptFigure' => TRUE]);
				return TRUE;
			});

		$l->property('customFont')
			->replaceCheck(function(string $customFont): bool {
				return \main\CustomizeUi::isCustomFont($customFont, \main\CustomizeUi::CUSTOM_FONTS);
			});

		$l->property('customTitleFont')
			->replaceCheck(function(string $customFont): bool {
				return \main\CustomizeUi::isCustomFont($customFont, \main\CustomizeUi::CUSTOM_TITLE_FONTS);
			});

	}

}
?>
