<?php
namespace quotation;

/**
 * Le nom d'une cotation de réseau, changé par le panneau de modification de l'onglet Cotations
 * (`page/quotation.p.php`).
 *
 * Ce qui est tenu ici :
 *
 *   - l'administrateur du réseau renomme une de ses cotations, et le panneau s'ouvre sur son nom ;
 *   - le nom passe par les contrôles de l'ajout (`Quotation::properties()`) : vide ou trop long, il
 *     est refusé par le schéma ; celui d'une autre cotation du réseau, dans la même filière et la
 *     même unité, par son message, retirée ou non ;
 *   - le doublon se juge sur la cotation telle qu'elle sera écrite : un nom et une espèce changés
 *     dans le même envoi se jugent ensemble ;
 *   - le nom ne se change ni sur une cotation de base, ni sur celle d'un autre réseau.
 *
 * Le réseau est G7 de `structure\FixtureLib`, le seul réseau du décor qui a un administrateur ; G3
 * sert d'autre réseau. Les espèces sont empruntées au référentiel, que toute base porte. Tout
 * s'écrit dans la transaction de chaque méthode, annulée à la fin.
 *
 * Lancement : dev/test package=quotation file=CommunityRename
 */
class CommunityRenameTest extends ResponseRouteTest {

	const ADMIN = 'decor.g7.admin@example.org';

	const UPDATE = 'quotation/quotation:update';
	const DO_UPDATE = 'quotation/quotation:doUpdate';

	protected function getNetwork(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G7);
	}

	private function getNetworkOther(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G3);
	}

	/**
	 * Une cotation du réseau, par le geste de l'onglet.
	 */
	private function createQuotation(\structure\Structure $eStructureCommunity, string $name, array $input = []): Quotation {

		CommunityLib::createQuotation($eStructureCommunity, $input + [
			'name' => $name,
			'unit' => CommunityLib::getUnits()->first()['id'],
			'sector' => SectorLib::getByCommunity($eStructureCommunity)->first()['id'],
		]);

		return Quotation::model()
			->select(['id', 'community', 'name', 'plant', 'seasonMonths'])
			->whereCommunity($eStructureCommunity)
			->whereName($name)
			->whereStatus(Quotation::ACTIVE)
			->get();

	}

	private function getName(Quotation $eQuotation): string {

		return Quotation::model()
			->select(['name'])
			->whereId($eQuotation['id'])
			->get()['name'];

	}

	/**
	 * Le panneau de modification envoyé avec ce nom, l'espèce posée sauf autre choix, et la saison
	 * telle qu'il la poste.
	 */
	private function rename(Quotation $eQuotation, string $name, ?string $plant = NULL): array {

		return $this->callRoute('POST', self::DO_UPDATE, $this->getUser(self::ADMIN), post: [
			'id' => (string)$eQuotation['id'],
			'name' => $name,
			'plant' => $plant ?? ($eQuotation['plant']->empty() ? '' : (string)$eQuotation['plant']['id']),
			'seasonMonths' => array_merge([''], array_map(strval(...), $eQuotation['seasonMonths'])),
		]);

	}

	public function testAdministratorRenames(): void {

		$eQuotation = $this->createQuotation($this->getNetwork(), 'zzTest nom d\'origine');

		[$action, $data] = $this->callRoute('GET', self::UPDATE, $this->getUser(self::ADMIN), get: ['id' => (string)$eQuotation['id']]);

		$this->assertEquals(\ViewAction::class, $action, 'le panneau de modification s\'ouvre');
		$this->assertEquals('zzTest nom d\'origine', $data->eQuotation['name'], 'sur le nom de la cotation');

		// Le rendu du panneau ne lève rien : son champ Nom lit le nom de la cotation.
		new CommunityUi()->updateQuotation($data->eQuotation);

		[$action] = $this->rename($eQuotation, 'zzTest nom changé');

		$this->assertEquals(\ReloadAction::class, $action, 'l\'administrateur renomme la cotation, et l\'onglet se recharge');
		$this->assertEquals('zzTest nom changé', $this->getName($eQuotation), 'le nom est écrit');

		$eQuotation['name'] = 'zzTest nom changé';

		[$action] = $this->rename($eQuotation, 'zzTest NOM CHANGÉ');

		$this->assertEquals(\ReloadAction::class, $action, 'changer la casse de son propre nom n\'est pas un doublon');

	}

	public function testNameIsChecked(): void {

		$eQuotation = $this->createQuotation($this->getNetwork(), 'zzTest nom contrôlé');

		$length = Quotation::model()->getPropertyRange('name')[1];

		foreach([
			'un nom vide' => '',
			'un nom trop long' => str_repeat('a', $length + 1),
		] as $case => $name) {

			$this->assertEquals([\FailAction::class, 'Quotation::name.check'], $this->rename($eQuotation, $name), $case.' est refusé');

		}

		$this->assertTrue(AlertUi::getError('Quotation::name.check') !== NULL, 'et le refus a son message');
		$this->assertEquals('zzTest nom contrôlé', $this->getName($eQuotation), 'la cotation garde son nom');

	}

	public function testDuplicateIsRefused(): void {

		$ePlant = \reference\Plant::model()
			->select(['id'])
			->whereStatus(\reference\Plant::ACTIVE)
			->sort(['name' => SORT_ASC])
			->get();

		if($this->assertDecorPresent($ePlant->notEmpty(), 'une espèce active au référentiel') === FALSE) {
			return;
		}

		$this->createQuotation($this->getNetwork(), 'zzTest nom pris');
		$eQuotationPlant = $this->createQuotation($this->getNetwork(), 'zzTest nom pris avec espèce', ['plant' => (string)$ePlant['id']]);
		$eQuotation = $this->createQuotation($this->getNetwork(), 'zzTest nom à changer');

		$this->assertEquals([\FailAction::class, 'Quotation::name.duplicate'], $this->rename($eQuotation, 'zzTest nom pris'), 'le nom d\'une autre cotation du réseau est refusé');
		$this->assertEquals([\FailAction::class, 'Quotation::name.duplicate'], $this->rename($eQuotation, 'ZZTEST NOM PRIS'), 'sans égard à la casse, comme la clé unique');
		$this->assertTrue(AlertUi::getError('Quotation::name.duplicate') !== NULL, 'et le refus a son message');
		$this->assertEquals('zzTest nom à changer', $this->getName($eQuotation), 'la cotation garde son nom');

		// Le nom et l'espèce changés ensemble se jugent ensemble : le nom pris avec cette espèce est
		// refusé, et le nom pris sans espèce passe avec elle.
		$this->assertEquals([\FailAction::class, 'Quotation::name.duplicate'], $this->rename($eQuotation, 'zzTest nom pris avec espèce', (string)$ePlant['id']), 'un nom et une espèce qui font le double d\'une autre sont refusés');

		[$action] = $this->rename($eQuotation, 'zzTest nom pris', (string)$ePlant['id']);
		$this->assertEquals(\ReloadAction::class, $action, 'un nom pris sans espèce passe avec une espèce qui l\'en distingue');

		// Retirée, la cotation reste sous la clé unique : son nom avec son espèce se refuse par un autre message.
		CommunityLib::deleteQuotation($this->getNetwork(), $eQuotationPlant);

		$eQuotation['name'] = 'zzTest nom pris';
		$eQuotation['plant'] = $ePlant;

		$this->assertEquals([\FailAction::class, 'Quotation::name.duplicateInactive'], $this->rename($eQuotation, 'zzTest nom pris avec espèce'), 'le nom d\'une cotation retirée de même espèce est refusé');
		$this->assertEquals('zzTest nom pris', $this->getName($eQuotation), 'la cotation garde son nom');

	}

	public function testRenameIsRefused(): void {

		// Les relevés ouverts sur l'autre réseau aussi : c'est alors le droit qui refuse, et non l'état.
		$eFeature = \structure\FeatureLib::readByStructure($this->getNetworkOther());
		$eFeature['hasQuotation'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasQuotation']);
		$this->forgetMemoization();

		$eQuotationOther = $this->createQuotation($this->getNetworkOther(), 'zzTest nom d\'un autre réseau');

		// La cotation de base se pose dans la transaction quand la base ne la porte pas (`QuotationBaseFixture`)
		$eQuotationBase = $this->getQuotationBase('Courgette verte');

		$nameBase = $eQuotationBase['name'];

		foreach([
			'une cotation de base' => $eQuotationBase,
			'la cotation d\'un autre réseau' => $eQuotationOther,
		] as $case => $eQuotation) {

			[$action] = $this->rename($eQuotation, 'zzTest nom forcé');

			$this->assertEquals(\NotAllowedAction::class, $action, $case.' ne se renomme pas');

		}

		$this->assertEquals($nameBase, $this->getName($eQuotationBase), 'la cotation de base garde son nom');
		$this->assertEquals('zzTest nom d\'un autre réseau', $this->getName($eQuotationOther), 'celle de l\'autre réseau aussi');

	}

}
?>
