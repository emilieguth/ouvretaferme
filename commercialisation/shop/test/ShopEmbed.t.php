<?php
namespace shop;

/**
 * Une boutique réservée à l'intégration (Shop.embedOnly) a l'adresse du site qui l'intègre
 * (Shop.embedUrl) : c'est vers elle que la page publique de la boutique redirige un visiteur
 * venu d'ailleurs (Shop::isEmbedRequired()). Sans adresse, la page publique tombe.
 *
 * Lancement : dev/test package=shop file=ShopEmbed
 */
class ShopEmbedTest extends \Test {

	private function build(array $properties, array $input, array $values = []): \FailWatch {

		$eShop = new Shop($values + ['id' => 1, 'embedUrl' => NULL, 'embedOnly' => FALSE]);

		$fw = new \FailWatch();
		$eShop->build($properties, $input, new \PropertyList('update'));

		return $fw;

	}

	public function testEmbedOnlyWithoutUrlIsRefused(): void {

		$fw = $this->build(['embedUrl', 'embedOnly'], ['embedUrl' => '', 'embedOnly' => '1']);
		$this->assertTrue($fw->has('Shop::embedOnly.url'), 'adresse vide : '.json_encode($fw->get()));

		// Une adresse faite d'espaces, que build() ramène à NULL
		$fw = $this->build(['embedUrl', 'embedOnly'], ['embedUrl' => '   ', 'embedOnly' => '1']);
		$this->assertTrue($fw->has('Shop::embedOnly.url'), 'adresse faite d\'espaces : '.json_encode($fw->get()));

	}

	/** L'API peut poser embedOnly seul : l'adresse en base fait foi. */
	public function testEmbedOnlyAloneReadsTheStoredUrl(): void {

		$fw = $this->build(['embedOnly'], ['embedOnly' => '1']);
		$this->assertTrue($fw->has('Shop::embedOnly.url'), 'aucune adresse en base : '.json_encode($fw->get()));

		$fw = $this->build(['embedOnly'], ['embedOnly' => '1'], ['embedUrl' => 'https://example.org/boutique']);
		$this->assertTrue($fw->ok(), 'adresse en base : '.json_encode($fw->get()));

	}

	public function testEmbedOnlyWithUrlIsAccepted(): void {

		$fw = $this->build(['embedUrl', 'embedOnly'], ['embedUrl' => 'https://example.org/boutique', 'embedOnly' => '1']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

	}

	/** C'est ce que poste « Supprimer l'intégration » : ni adresse ni réserve. */
	public function testNoIntegrationIsAccepted(): void {

		$fw = $this->build(['embedUrl', 'embedOnly'], []);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

	}

}
?>
