<?php
namespace selling;

/**
 * Un module d'un poste de caisse part-il dans la démonstration ?
 *
 * Rien d'un poste de caisse ne se copie (décidé le 2026-11-14) : le service porte le secret qui
 * scelle les ventes d'un appareil réel, et ses alertes, ses ventes en cours et ses ventes mises de
 * côté ne valent que pour lui. Les modules s'écartent un par un dans
 * `StructureObserverLib::getDemoModulesExclude()`, que rien ne rappelle à qui en ajoute un : la
 * sentinelle dérive la famille de son nom et refuse le module neuf qui partirait.
 *
 * Les colonnes qu'un poste pose sur une vente partent vides elles aussi : celles-là ne se dérivent
 * d'aucun nom, elles sont déclarées ici.
 *
 * Ses angles morts : un module du poste de caisse nommé autrement que `MarketDevice…`, et une
 * colonne neuve qu'un poste écrirait sur la vente ou sur un autre module copié, que rien ne
 * distingue d'une colonne de marché.
 *
 * Lancement : dev/test package=selling file=DemoMarketDeviceSentinel
 */
class DemoMarketDeviceSentinelTest extends \Test {

	/**
	 * Ce qu'un poste de caisse écrit sur la vente qu'il envoie, que la copie vide.
	 */
	const SALE_PROPERTIES = [
		'marketSequence' => 'numéro de suite de la vente sur l\'appareil',
		'marketChainHash' => 'maillon de la chaîne locale de l\'appareil',
		'marketSeal' => 'sceau de la vente, calculé avec le secret de l\'appareil',
		'marketSoldAt' => 'heure de vente dite par l\'appareil',
	];

	public function testMarketDeviceModuleIsNotCopied(): void {

		$found = 0;

		foreach(\structure\DemoLib::getModules() as $module => $m) {

			if(str_starts_with($module, 'selling\\MarketDevice') === FALSE) {
				continue;
			}

			$found++;

			$this->assertFalse(
				\structure\DemoLib::canCopyModule($m),
				$module." est un module du poste de caisse et part dans la démonstration : l'ajouter à getDemoModulesExclude() de commercialisation/selling/lib/Structure.o.php"
			);

		}

		$this->assertTrue($found > 0, "Aucun module selling\\MarketDevice… : la famille a changé de nom, et cette sentinelle ne garde plus rien");

	}

	public function testMarketDevicePropertyOfSaleIsNotCopied(): void {

		$propertiesExclude = \structure\DemoLib::getPropertiesExclude()['selling\\Sale'] ?? [];

		foreach(self::SALE_PROPERTIES as $property => $reason) {

			if($this->assertTrue(Sale::model()->hasProperty($property), "SALE_PROPERTIES : selling\\Sale.".$property." n'existe plus, l'entrée se retire, et la colonne qui l'a remplacée s'écarte de la copie") === FALSE) {
				continue;
			}

			$this->assertTrue(
				in_array($property, $propertiesExclude),
				"selling\\Sale.".$property." (".$reason.") part dans la démonstration : l'ajouter à getDemoPropertiesExclude() de commercialisation/selling/lib/Structure.o.php"
			);

		}

	}

}
?>
