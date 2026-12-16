<?php
namespace quotation;

/**
 * L'espèce d'une cotation de réseau, posée à l'ajout (`community:doCreateQuotation`) ou par le
 * panneau de modification de l'onglet Cotations (`page/quotation.p.php`).
 *
 * Ce qui est tenu ici :
 *
 *   - l'ajout prend l'espèce postée, la cotation reste possible sans elle, et une espèce hors du
 *     référentiel est refusée ;
 *   - l'administrateur du réseau pose, change et retire l'espèce d'une de ses cotations, et le
 *     panneau s'ouvre sur l'espèce posée, nom et vignette compris ;
 *   - l'espèce ne se règle ni sur une cotation de base, ni sur celle d'un autre réseau, ni par un
 *     membre qui n'administre pas le réseau ;
 *   - une espèce qui ferait de la cotation le double d'une autre du réseau est refusée par un
 *     message, et le double d'une cotation retirée, que la clé unique de la table tient aussi,
 *     par un autre ;
 *   - la recherche du champ rend des espèces du référentiel, l'élément de la propriété.
 *
 * Le réseau est G7 de `structure\FixtureLib`, le seul réseau du décor qui a un administrateur ; G3
 * sert d'autre réseau. Les espèces sont empruntées au référentiel, que toute base porte. Tout
 * s'écrit dans la transaction de chaque méthode, annulée à la fin.
 *
 * Lancement : dev/test package=quotation file=CommunityPlant
 */
class CommunityPlantTest extends ResponseRouteTest {

	const ADMIN = 'decor.g7.admin@example.org';

	/** Membre de G3 sans l'administrer, et étranger à G7. */
	const MEMBER = 'decor.f1.admin@example.org';

	const UPDATE = 'quotation/quotation:update';
	const DO_UPDATE = 'quotation/quotation:doUpdate';

	protected function getNetwork(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G7);
	}

	private function getNetworkOther(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G3);
	}

	/**
	 * Deux espèces actives du référentiel, les premières par leur nom.
	 */
	private function getPlants(): \Collection {

		return \reference\Plant::model()
			->select(['id', 'name', 'fqn'])
			->whereStatus(\reference\Plant::ACTIVE)
			->sort(['name' => SORT_ASC])
			->getCollection(0, 2);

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
			->select(['id', 'community', 'name', 'plant', 'seasonMonths', 'status'])
			->whereCommunity($eStructureCommunity)
			->whereName($name)
			->whereStatus(Quotation::ACTIVE)
			->get();

	}

	private function getPlant(Quotation $eQuotation): ?int {

		$ePlant = Quotation::model()
			->select(['plant'])
			->whereId($eQuotation['id'])
			->get()['plant'];

		return $ePlant->empty() ? NULL : $ePlant['id'];

	}

	/**
	 * Le panneau de modification envoyé avec une espèce, le nom inchangé et la saison telle qu'il la
	 * poste : la valeur vide, puis les mois cochés.
	 */
	private function update(Quotation $eQuotation, string $email, string $plant): array {

		return $this->callRoute('POST', self::DO_UPDATE, $this->getUser($email), post: [
			'id' => (string)$eQuotation['id'],
			'name' => $eQuotation['name'],
			'plant' => $plant,
			'seasonMonths' => array_merge([''], array_map(strval(...), $eQuotation['seasonMonths'])),
		]);

	}

	public function testCreationTakesPlant(): void {

		$cPlant = $this->getPlants();

		if($this->assertDecorPresent($cPlant->count() === 2, 'deux espèces actives au référentiel') === FALSE) {
			return;
		}

		$ePlant = $cPlant->first();

		$eQuotationPlant = $this->createQuotation($this->getNetwork(), 'zzTest espèce à l\'ajout', ['plant' => (string)$ePlant['id']]);
		$this->assertEquals($ePlant['id'], $eQuotationPlant['plant']['id'], 'l\'ajout prend l\'espèce postée');

		$eQuotationEmpty = $this->createQuotation($this->getNetwork(), 'zzTest sans espèce', ['plant' => '']);
		$this->assertTrue($eQuotationEmpty['plant']->empty(), 'et la cotation reste possible sans espèce');

		$fw = new \FailWatch();

		try {
			$this->createQuotation($this->getNetwork(), 'zzTest espèce inconnue', ['plant' => (string)(\reference\PlantLib::ID_FLOOR_OWNED + 1)]);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Quotation::plant.check'), 'une espèce hors du référentiel est refusée');

	}

	public function testAdministratorSetsPlant(): void {

		$cPlant = $this->getPlants();

		if($this->assertDecorPresent($cPlant->count() === 2, 'deux espèces actives au référentiel') === FALSE) {
			return;
		}

		$ePlant = $cPlant->first();
		$ePlantOther = $cPlant->last();

		$eQuotation = $this->createQuotation($this->getNetwork(), 'zzTest espèce réglée');

		[$action] = $this->update($eQuotation, self::ADMIN, (string)$ePlant['id']);

		$this->assertEquals(\ReloadAction::class, $action, 'l\'administrateur pose l\'espèce, et l\'onglet se recharge');
		$this->assertEquals($ePlant['id'], $this->getPlant($eQuotation), 'l\'espèce est écrite');

		[$action, $data] = $this->callRoute('GET', self::UPDATE, $this->getUser(self::ADMIN), get: [
			'id' => (string)$eQuotation['id'],
		]);

		$this->assertEquals(\ViewAction::class, $action, 'le panneau de modification s\'ouvre');
		$this->assertEquals($ePlant->extracts(['id', 'name', 'fqn']), $data->eQuotation['plant']->extracts(['id', 'name', 'fqn']), 'sur l\'espèce posée, nom et vignette compris');

		// Le rendu du panneau ne lève rien : son champ Espèce lit l'id de l'espèce posée, et son
		// sous-titre le nom de l'unité, que le catalogue doit charger.
		new CommunityUi()->updateQuotation($data->eQuotation);

		$this->update($eQuotation, self::ADMIN, (string)$ePlantOther['id']);
		$this->assertEquals($ePlantOther['id'], $this->getPlant($eQuotation), 'l\'espèce se change');

		[$action] = $this->update($eQuotation, self::ADMIN, (string)$ePlantOther['id']);
		$this->assertEquals(\ReloadAction::class, $action, 'enregistrer la même espèce n\'est pas un doublon');

		$this->update($eQuotation, self::ADMIN, '');
		$this->assertEquals(NULL, $this->getPlant($eQuotation), 'et se retire, le champ vidé');

	}

	public function testPlantIsRefused(): void {

		$cPlant = $this->getPlants();

		if($this->assertDecorPresent($cPlant->count() === 2, 'deux espèces actives au référentiel') === FALSE) {
			return;
		}

		$ePlant = $cPlant->first();

		// Les relevés ouverts sur l'autre réseau aussi : c'est alors le droit qui refuse, et non l'état.
		$eFeature = \structure\FeatureLib::readByStructure($this->getNetworkOther());
		$eFeature['hasQuotation'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasQuotation']);
		$this->forgetMemoization();

		$eQuotationOwn = $this->createQuotation($this->getNetwork(), 'zzTest espèce du réseau');
		$eQuotationOther = $this->createQuotation($this->getNetworkOther(), 'zzTest espèce d\'un autre réseau');

		// La cotation de base se pose dans la transaction quand la base ne la porte pas (`QuotationBaseFixture`)
		$eQuotationBase = $this->getQuotationBase('Courgette verte');

		$plantBase = $this->getPlant($eQuotationBase);

		foreach([
			'une cotation de base' => [$eQuotationBase, self::ADMIN],
			'la cotation d\'un autre réseau' => [$eQuotationOther, self::ADMIN],
			'un membre qui n\'administre pas le réseau' => [$eQuotationOther, self::MEMBER],
			'un compte étranger au réseau' => [$eQuotationOwn, self::MEMBER],
		] as $case => [$eQuotation, $email]) {

			[$action] = $this->callRoute('GET', self::UPDATE, $this->getUser($email), get: ['id' => (string)$eQuotation['id']]);

			$this->assertEquals(\NotAllowedAction::class, $action, $case.' : le panneau ne s\'ouvre pas');

			[$action] = $this->update($eQuotation, $email, (string)$ePlant['id']);

			$this->assertEquals(\NotAllowedAction::class, $action, $case.' : l\'espèce ne se règle pas');

		}

		$this->assertEquals($plantBase, $this->getPlant($eQuotationBase), 'la cotation de base garde son espèce');
		$this->assertEquals(NULL, $this->getPlant($eQuotationOther), 'celle de l\'autre réseau reste sans espèce');
		$this->assertEquals(NULL, $this->getPlant($eQuotationOwn), 'et celle du réseau aussi');

	}

	public function testDuplicateIsRefused(): void {

		$cPlant = $this->getPlants();

		if($this->assertDecorPresent($cPlant->count() === 2, 'deux espèces actives au référentiel') === FALSE) {
			return;
		}

		$ePlant = $cPlant->first();

		// Deux homonymes, de même filière et de même unité, que seule l'espèce sépare.
		$eQuotationPlant = $this->createQuotation($this->getNetwork(), 'zzTest espèce en double', ['plant' => (string)$ePlant['id']]);
		$eQuotationEmpty = $this->createQuotation($this->getNetwork(), 'zzTest espèce en double');

		$this->assertEquals([\FailAction::class, 'Quotation::name.duplicate'], $this->update($eQuotationEmpty, self::ADMIN, (string)$ePlant['id']), 'l\'espèce de l\'homonyme est refusée');
		$this->assertEquals(NULL, $this->getPlant($eQuotationEmpty), 'la cotation reste sans espèce');

		$this->assertEquals([\FailAction::class, 'Quotation::name.duplicate'], $this->update($eQuotationPlant, self::ADMIN, ''), 'retirer l\'espèce de l\'autre homonyme aussi');
		$this->assertEquals($ePlant['id'], $this->getPlant($eQuotationPlant), 'elle garde son espèce');

		// Retirée, la cotation reste en base sous la clé unique : la recréer avec la même espèce se refuse par un message.
		CommunityLib::deleteQuotation($this->getNetwork(), $eQuotationPlant);

		$fw = new \FailWatch();

		try {
			$this->createQuotation($this->getNetwork(), 'zzTest espèce en double', ['plant' => (string)$ePlant['id']]);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Quotation::name.duplicateInactive'), 'une homonyme retirée avec la même espèce refuse l\'ajout, par son propre message');

		$this->assertEquals([\FailAction::class, 'Quotation::name.duplicateInactive'], $this->update($eQuotationEmpty, self::ADMIN, (string)$ePlant['id']), 'et le changement d\'espèce');
		$this->assertEquals(NULL, $this->getPlant($eQuotationEmpty), 'la cotation reste sans espèce');

	}

	public function testQueryPlant(): void {

		$cPlant = $this->getPlants();

		if($this->assertDecorPresent($cPlant->count() === 2, 'deux espèces actives au référentiel') === FALSE) {
			return;
		}

		$ePlant = $cPlant->first();

		[$action, $data] = $this->callRoute('POST', 'quotation/community:queryPlant', $this->getUser(self::ADMIN), post: [
			'id' => (string)$this->getNetwork()['id'],
			'query' => $ePlant['name'],
		]);

		$this->assertEquals(\ViewAction::class, $action, 'l\'administrateur cherche une espèce');
		$this->assertTrue($data->cPlant->find(fn(\Element $e) => $e->is($ePlant))->notEmpty(), 'la recherche rend l\'espèce du référentiel par son nom');

		[$action] = $this->callRoute('POST', 'quotation/community:queryPlant', $this->getUser(self::MEMBER), post: [
			'id' => (string)$this->getNetwork()['id'],
			'query' => $ePlant['name'],
		]);

		$this->assertEquals(\NotAllowedAction::class, $action, 'un compte étranger au réseau ne cherche pas');

	}

}
?>
