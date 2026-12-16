<?php
namespace proof;

/**
 * Le code d'une adresse de dépôt sorti de sa structure cesse de valoir (`company\ProofAddressLib::expire()`) :
 * l'échéance avance à 48 h, la suivante naît à la lecture d'après, et l'adresse neuve n'est jamais avancée.
 *
 * Le décor est F1, dans la transaction du test : la table des adresses est en base commune, que cette
 * transaction couvre aussi. `createdAt` est posé par `NOW()` du serveur SQL, que l'horloge du test ne fige pas :
 * le décor date l'adresse sortie à la main.
 *
 * Lancement : dev/test package=proof file=EmailAddressExpire
 */
class EmailAddressExpireTest extends ProofFixtureTest {

	const NOW = '2026-10-27 10:00:00';
	const CREATED_BEFORE = '2026-06-01 00:00:00';

	public function testTheLeakedAddressExpiresAndTheNextOneIsKept(): void {

		$this->setClock(self::NOW);

		$eStructure = $this->getStructureFull();
		$eProofAddressLeaked = $this->createLeaked($eStructure);

		$this->assertEquals(1, \company\ProofAddressLib::countExpirable($eStructure, self::CREATED_BEFORE), 'le compte à blanc voit l\'adresse sortie');
		$this->assertEquals(1, \company\ProofAddressLib::expire($eStructure, self::CREATED_BEFORE), 'elle est avancée');
		$this->assertEquals('2026-10-29 10:00:00', $this->reloadAddress($eProofAddressLeaked)['expiresAt'], 'à 48 h');

		$cProofAddress = \company\ProofAddressLib::getValid($eStructure);

		$this->assertEquals(2, $cProofAddress->count(), 'la lecture suivante fait naître la suivante, les deux marchent pendant 48 h');

		$eProofAddressNext = $cProofAddress->last();

		$this->assertEquals('2027-10-29 10:00:00', $eProofAddressNext['expiresAt'], 'la suivante prend la suite de l\'adresse avancée');

		$this->assertEquals(0, \company\ProofAddressLib::countExpirable($eStructure, self::CREATED_BEFORE), 'rejoué, le compte à blanc ne voit plus rien');
		$this->assertEquals(0, \company\ProofAddressLib::expire($eStructure, self::CREATED_BEFORE), 'rejoué, rien n\'est avancé');
		$this->assertEquals('2027-10-29 10:00:00', $this->reloadAddress($eProofAddressNext)['expiresAt'], 'l\'adresse neuve, née après le seuil, garde son année');

		$this->setClock('2026-10-28 08:00:00');

		$this->assertEquals(0, \company\ProofAddressLib::expire($eStructure, self::CREATED_BEFORE), 'une adresse qui expire dans moins de 48 h n\'est pas repoussée');
		$this->assertEquals('2026-10-29 10:00:00', $this->reloadAddress($eProofAddressLeaked)['expiresAt'], 'son échéance ne bouge pas');

		$this->setClock('2026-10-29 10:00:01');

		$this->assertTrue(\company\ProofAddressLib::getByCode($eProofAddressLeaked['code'])->isExpired(), 'passé les 48 h, le code sorti est expiré');
		$this->assertFalse(\company\ProofAddressLib::getByCode($eProofAddressNext['code'])->isExpired(), 'et la suivante marche');

	}

	public function testAnAddressBornAfterTheThresholdIsNotTouched(): void {

		$this->setClock(self::NOW);

		$eStructure = $this->getStructureFull();
		$eProofAddressLeaked = $this->createLeaked($eStructure);

		$this->assertEquals(0, \company\ProofAddressLib::expire($eStructure, '2026-01-01 00:00:00'), 'une adresse née après le seuil n\'a pas pu sortir');
		$this->assertEquals('2027-10-27 10:00:00', $this->reloadAddress($eProofAddressLeaked)['expiresAt'], 'elle garde son année');

	}

	/**
	 * L'adresse en cours, datée d'avant le seuil. `createdAt` est posé par le modèle et jamais par un geste :
	 * le décor l'écrit directement, aucun `build()` n'ayant de valeur postée à valider, dans la transaction du
	 * test qui l'annule. Le décor retire d'abord les adresses de la structure, qui peut en porter une lue par
	 * un écran de la dev.
	 */
	private function createLeaked(\structure\Structure $eStructure): \company\ProofAddress {

		\company\ProofAddress::model()
			->whereStructure($eStructure)
			->delete();

		$eProofAddress = \company\ProofAddressLib::getCurrent($eStructure);

		\company\ProofAddress::model()->update($eProofAddress, ['createdAt' => '2026-01-01 00:00:00']);

		return $eProofAddress;

	}

	private function reloadAddress(\company\ProofAddress $eProofAddress): \company\ProofAddress {

		return \company\ProofAddress::model()
			->select(\company\ProofAddress::getSelection())
			->whereId($eProofAddress)
			->get();

	}

}
?>
