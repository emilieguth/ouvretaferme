<?php
namespace amap;

class StructureObserverLib {

	/**
	 * L'AMAP, sous les structures du drapeau (`AmapSetting::getStructures()`) : lancée quand elles valent
	 * `TRUE`, en bêta pour celles de la liste. Les comptes de la bêta n'y entrent pas, une leçon se lisant
	 * par structure. L'environnement est un paramètre pour qu'un test lise ceux que le dev ne prend pas.
	 */
	public static function getFeatures(string $environment = LIME_ENV): array {

		$structures = AmapSetting::getStructures($environment);

		return [
			'amap-amap' => [
				'launched' => ($structures === TRUE),
				'accepts' => fn(\structure\Structure $eStructure): bool => (is_array($structures) and in_array($eStructure['id'], $structures, TRUE)),
			],
		];

	}

	public static function createStructure(\structure\Structure $eStructure): void {

		if($eStructure->isAmap()) {

			// Seul le formulaire de création construit le jour (`ConfigurationLib::buildForStructure()`) : une AMAP née
			// d'un script ou d'un test n'en porte pas.
			$day = $eStructure->offsetExists('eConfigurationAmap') ? $eStructure['eConfigurationAmap']['day'] : NULL;

			ConfigurationLib::createForStructure($eStructure, $day);

		}

	}

	/**
	 * La fermeture d'une AMAP, dans la transaction de `StructureLib::close()`, qui a déjà relu sous verrou
	 * ce qui la retient (`CloseLib::lockForClose()`). Les producteurs qui ne doivent plus rien la quittent
	 * tout de suite. La fin (`CloseLib::finish()`) attend que la fermeture
	 * soit validée : elle n'a pas lieu si la fermeture est annulée, et quand rien ne court, l'AMAP est
	 * finie dans le même geste.
	 *
	 * Une autre structure sort avant toute lecture : sa fermeture n'est jamais refusée ici.
	 */
	public static function closeStructure(\structure\Structure $eStructure): void {

		if($eStructure->isAmap() === FALSE) {
			return;
		}

		CloseLib::archiveIdle($eStructure);

		Producer::model()->afterCommit('amap-finish-'.$eStructure['id'], fn() => CloseLib::finish($eStructure));

	}

}
?>
