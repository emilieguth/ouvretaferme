<?php
namespace quotation;

/**
 * La saison qu'un réseau donne pour lui seul à une cotation de la mercuriale générale, par le panneau
 * « Modifier la cotation » de son onglet Cotations (`community:updateSeason`, `community:doUpdateSeason`).
 *
 * Ce qui est tenu ici :
 *
 *   - l'administrateur du réseau règle la saison d'une cotation générale, enregistrée dans la ligne du
 *     réseau (`CommunityQuotation`), et la cotation générale garde la sienne ;
 *   - le panneau s'ouvre sur une cotation générale et pas sur une du réseau, qui a le sien ;
 *   - un membre qui n'administre pas le réseau, un POST forgé sur une cotation du réseau ou d'un autre
 *     réseau, un nom ou une espèce postés avec la saison, ne changent rien d'autre que la saison du réseau ;
 *   - la saison effective se lit par l'onglet (`CommunityLib::getCatalog()`), par la grille des réponses
 *     (`ResponseLib::getQuotations()`) et par les relevés du réseau (`ReferenceLib::getByCommunity()`),
 *     et pas par un autre réseau ;
 *   - éteindre garde la saison, rallumer la garde aussi, et la ligne disparait quand elle n'éteint rien
 *     et ne porte aucune saison ;
 *   - cocher les mois de la mercuriale générale retire la saison du réseau.
 *
 * Le réseau est G7 de `structure\FixtureLib`, le seul réseau du décor qui a un administrateur ; G3
 * sert d'autre réseau. La cotation générale se pose dans la transaction (`QuotationBaseFixture`), puis
 * se relit par le catalogue de G7, qui dit qu'aucune filière désactivée ne la verrouille. Tout s'écrit dans
 * la transaction de chaque méthode, annulée à la fin.
 *
 * Lancement : dev/test package=quotation file=CommunityQuotationSeason
 */
class CommunityQuotationSeasonTest extends ResponseRouteTest {

	const ADMIN = 'decor.g7.admin@example.org';

	/** Membre de G3 sans l'administrer, et étranger à G7. */
	const MEMBER = 'decor.f1.admin@example.org';

	const UPDATE = 'quotation/community:updateSeason';

	const DO_UPDATE = 'quotation/community:doUpdateSeason';

	protected function getNetwork(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G7);
	}

	private function getNetworkOther(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G3);
	}

	/**
	 * Une cotation générale qui n'est pas de saison toute l'année, posée dans la transaction et relue par le
	 * catalogue de G7 : un mois hors de sa saison générale existe, et le réseau peut la régler autrement.
	 */
	private function getGeneral(): Quotation {

		$eQuotationGeneral = $this->createQuotationBase('zzTest générale de mai à octobre', [5, 6, 7, 8, 9, 10]);

		$eQuotation = CommunityLib::getCatalog($this->getNetwork())
			->find(fn(Quotation $eQuotation) => (
				$eQuotation->is($eQuotationGeneral) and
				$eQuotation['locked'] === FALSE
			))
			->first();

		return $eQuotation ?? new Quotation();

	}

	/**
	 * Une cotation du réseau, par le geste de l'onglet.
	 */
	private function createNetworkQuotation(\structure\Structure $eStructureCommunity, string $name): Quotation {

		CommunityLib::createQuotation($eStructureCommunity, [
			'name' => $name,
			'unit' => CommunityLib::getUnits()->first()['id'],
			'sector' => SectorLib::getByCommunity($eStructureCommunity)->first()['id'],
		]);

		return Quotation::model()
			->select(['id', 'community', 'name', 'seasonMonths'])
			->whereCommunity($eStructureCommunity)
			->whereName($name)
			->get();

	}

	private function update(Quotation $eQuotation, string $email, array $months, \structure\Structure $eStructureCommunity = new \structure\Structure(), array $post = []): array {

		$eStructureCommunity = $eStructureCommunity->empty() ? $this->getNetwork() : $eStructureCommunity;

		return $this->callRoute('POST', self::DO_UPDATE, $this->getUser($email), post: $post + [
			'id' => (string)$eStructureCommunity['id'],
			'quotation' => (string)$eQuotation['id'],
			'seasonMonths' => array_merge([''], array_map(strval(...), $months)),
		]);

	}

	private function exclude(Quotation $eQuotation, bool $active): void {
		CommunityLib::updateExclusion($this->getNetwork(), ['quotation' => $eQuotation['id']], $active);
	}

	/**
	 * La ligne du réseau sur la cotation, `[excluded, seasonMonths]`, ou NULL sans ligne.
	 */
	private function getLine(Quotation $eQuotation, \structure\Structure $eStructureCommunity = new \structure\Structure()): ?array {

		$eCommunityQuotation = CommunityQuotation::model()
			->select(['excluded', 'seasonMonths'])
			->whereCommunity($eStructureCommunity->empty() ? $this->getNetwork() : $eStructureCommunity)
			->whereQuotation($eQuotation)
			->get();

		return $eCommunityQuotation->empty() ? NULL : [$eCommunityQuotation['excluded'], $eCommunityQuotation['seasonMonths']];

	}

	/**
	 * Ce que le réseau ne doit jamais changer à une cotation générale, `[nom, espèce, saison]`.
	 */
	private function readQuotation(Quotation $eQuotation): array {

		$eQuotation = Quotation::model()
			->select(['name', 'plant', 'seasonMonths'])
			->whereId($eQuotation)
			->get();

		return [$eQuotation['name'], $eQuotation['plant']['id'] ?? NULL, $eQuotation['seasonMonths']];

	}

	/**
	 * Un mois hors de la saison générale de la cotation.
	 */
	private function getMonthOff(Quotation $eQuotation): int {
		return array_values(array_diff(range(1, 12), $eQuotation['seasonMonthsGeneral'] ?? $eQuotation['seasonMonths']))[0];
	}

	public function testAdministratorSetsNetworkSeason(): void {

		$eQuotation = $this->getGeneral();

		if($this->assertDecorPresent($eQuotation->notEmpty(), 'une cotation générale active de G7, de saison partielle') === FALSE) {
			return;
		}

		$quotationBefore = $this->readQuotation($eQuotation);
		$monthOff = $this->getMonthOff($eQuotation);

		[$action, $data] = $this->callRoute('GET', self::UPDATE, $this->getUser(self::ADMIN), get: ['id' => (string)$this->getNetwork()['id'], 'quotation' => (string)$eQuotation['id']]);

		$this->assertEquals(\ViewAction::class, $action, 'le panneau s\'ouvre sur une cotation générale');
		$this->assertTrue($data->eQuotation->is($eQuotation), 'sur la cotation demandée');

		[$action] = $this->update($eQuotation, self::ADMIN, [$monthOff]);

		$this->assertEquals(\ReloadAction::class, $action, 'l\'administrateur règle la saison, et l\'onglet se recharge');
		$this->assertEquals([FALSE, [$monthOff]], $this->getLine($eQuotation), 'la saison est écrite dans la ligne du réseau, qui n\'éteint rien');
		$this->assertEquals($quotationBefore, $this->readQuotation($eQuotation), 'la cotation générale ne change pas');

		$eQuotationCatalog = CommunityLib::getCatalog($this->getNetwork(), $eQuotation)->first();

		$this->assertEquals([TRUE, [$monthOff], $quotationBefore[2]], [$eQuotationCatalog['seasonOwn'], $eQuotationCatalog['seasonMonths'], $eQuotationCatalog['seasonMonthsGeneral']], 'l\'onglet lit la saison du réseau, et garde la générale à côté');

	}

	public function testSeasonIsRefused(): void {

		$eQuotation = $this->getGeneral();

		if($this->assertDecorPresent($eQuotation->notEmpty(), 'une cotation générale active de G7, de saison partielle') === FALSE) {
			return;
		}

		// Les relevés ouverts sur l'autre réseau aussi : c'est alors le droit ou l'appartenance qui refuse.
		$eFeature = \structure\FeatureLib::readByStructure($this->getNetworkOther());
		$eFeature['hasQuotation'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasQuotation']);
		$this->forgetMemoization();

		$quotationBefore = $this->readQuotation($eQuotation);
		$monthOff = $this->getMonthOff($eQuotation);

		$eQuotationOwn = $this->createNetworkQuotation($this->getNetwork(), 'zzTest saison réseau, la sienne');
		$eQuotationOther = $this->createNetworkQuotation($this->getNetworkOther(), 'zzTest saison réseau, autre réseau');

		$this->assertEquals([\NotAllowedAction::class, NULL], $this->update($eQuotation, self::MEMBER, [$monthOff]), 'un compte étranger au réseau ne règle rien');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->update($eQuotation, self::ADMIN, [$monthOff], $this->getNetworkOther()), 'l\'administrateur de G7 ne règle pas la saison de G3');
		$this->assertEquals(NULL, $this->getLine($eQuotation, $this->getNetworkOther()), 'G3 n\'a aucune ligne');

		$this->assertEquals([\FailAction::class, 'CommunityQuotation::seasonMonths.general'], $this->update($eQuotationOwn, self::ADMIN, [$monthOff]), 'une cotation du réseau se règle sur elle-même, pas ici');
		$this->assertEquals(NULL, $this->getLine($eQuotationOwn), 'et rien n\'est écrit');

		$this->assertEquals([\FailAction::class, 'CommunityQuotation::quotation.active'], $this->update($eQuotationOther, self::ADMIN, [$monthOff]), 'la cotation d\'un autre réseau est refusée');

		[$action] = $this->callRoute('GET', self::UPDATE, $this->getUser(self::ADMIN), get: ['id' => (string)$this->getNetwork()['id'], 'quotation' => (string)$eQuotationOwn['id']]);
		$this->assertEquals(\NotExpectedAction::class, $action, 'le panneau de saison ne s\'ouvre pas sur une cotation du réseau');

		foreach([
			'aucun mois coché' => [[], 'CommunityQuotation::seasonMonths.empty'],
			'un mois hors de l\'année' => [[13], 'CommunityQuotation::seasonMonths.cast'],
		] as $case => [$months, $fail]) {
			$this->assertEquals([\FailAction::class, $fail], $this->update($eQuotation, self::ADMIN, $months), $case.' est refusé');
		}

		$this->assertEquals([\FailAction::class, 'CommunityQuotation::seasonMonths.cast'], $this->callRoute('POST', self::DO_UPDATE, $this->getUser(self::ADMIN), post: [
			'id' => (string)$this->getNetwork()['id'],
			'quotation' => (string)$eQuotation['id'],
		]), 'un envoi sans le champ est refusé');

		$this->assertEquals(NULL, $this->getLine($eQuotation), 'aucun refus n\'écrit de ligne');

		// Le nom et l'espèce postés avec la saison ne sont pas lus.
		[$action] = $this->update($eQuotation, self::ADMIN, [$monthOff], post: ['name' => 'zzTest nom forgé', 'plant' => '1']);

		$this->assertEquals(\ReloadAction::class, $action, 'la saison passe');
		$this->assertEquals($quotationBefore, $this->readQuotation($eQuotation), 'la cotation générale garde son nom, son espèce et sa saison');

		// La route de la cotation elle-même reste fermée à une cotation générale.
		[$action] = $this->callRoute('POST', 'quotation/quotation:doUpdate', $this->getUser(self::ADMIN), post: [
			'id' => (string)$eQuotation['id'],
			'name' => 'zzTest nom forgé',
			'plant' => '',
			'seasonMonths' => ['', (string)$monthOff],
		]);

		$this->assertEquals(\NotAllowedAction::class, $action, 'la cotation générale ne se modifie pas par sa propre route');
		$this->assertEquals($quotationBefore, $this->readQuotation($eQuotation), 'et ne change pas');

	}

	public function testEffectiveSeasonByReader(): void {

		$eQuotation = $this->getGeneral();

		if($this->assertDecorPresent($eQuotation->notEmpty(), 'une cotation générale active de G7, de saison partielle') === FALSE) {
			return;
		}

		$monthIn = $eQuotation['seasonMonths'][0];
		$monthOff = $this->getMonthOff($eQuotation);

		$this->setClock(sprintf('2027-%02d-15 10:00:00', $monthOff));

		$inResponse = fn() => ResponseLib::getQuotations($this->getNetwork(), new Response())->offsetExists($eQuotation['id']);

		// Le témoin : hors de la saison générale, la grille ne la demande pas.
		$this->assertFalse($inResponse(), 'hors de la saison générale, la réponse ne demande pas la cotation');

		$this->update($eQuotation, self::ADMIN, [$monthOff]);

		$this->assertTrue($inResponse(), 'dans la saison du réseau, elle la demande');

		$eQuotationOther = CommunityLib::getCatalog($this->getNetworkOther(), $eQuotation)->first();

		if($this->assertDecorPresent($eQuotationOther !== NULL, 'la cotation au catalogue de G3') === FALSE) {
			return;
		}

		$this->assertEquals([FALSE, $eQuotation['seasonMonths']], [$eQuotationOther['seasonOwn'], $eQuotationOther['seasonMonths']], 'un autre réseau garde la saison générale');

		// Les relevés du réseau : une cotation hors saison n'y figure que publiée. Le témoin est le
		// relevé avec la saison générale, à un mois où elle est de saison.
		$date = sprintf('2027-%02d-15', $monthIn);
		$this->setClock($date.' 10:00:00');

		$this->update($eQuotation, self::ADMIN, $eQuotation['seasonMonths']);

		if($this->assertDecorPresent(ReferenceLib::getByCommunity($this->getNetwork(), $date)->offsetExists($eQuotation['id']), 'la cotation au relevé de G7 dans sa saison générale') === FALSE) {
			return;
		}

		$this->update($eQuotation, self::ADMIN, [$monthOff]);

		$cQuotationPublished = ReferenceLib::getByCommunity($this->getNetwork(), $date);

		$this->assertFalse($cQuotationPublished->offsetExists($eQuotation['id']), 'hors de la saison du réseau et sans prix publié, elle sort de ses relevés');

	}

	/**
	 * L'arrêté de nuit publie selon la saison du réseau sur ses zones, et selon la saison générale ailleurs.
	 * Les lignes sont celles de `getDaily()`, réduites à ce que l'agrégation lit, comme dans EffectiveTest :
	 * trente structures qui déclarent un prix, rattachées au national, à G7 et à G3.
	 */
	public function testNightAggregateUsesNetworkSeason(): void {

		$eQuotation = $this->getGeneral();

		if($this->assertDecorPresent($eQuotation->notEmpty(), 'une cotation générale active de G7, de saison partielle') === FALSE) {
			return;
		}

		$monthOff = $this->getMonthOff($eQuotation);
		$dateOff = sprintf('2027-%02d-15', $monthOff);
		$dateIn = sprintf('2027-%02d-15', $eQuotation['seasonMonths'][0]);

		$rows = [];

		foreach(range(1, 30) as $structureId) {
			$rows[$structureId] = [
				'eStructure' => new \structure\Structure(['id' => $structureId]),
				'quotation' => $eQuotation['id'],
				'type' => Suggestion::PRIVATE,
				'areas' => [
					[Reference::COUNTRY, 'FR'],
					[Reference::COMMUNITY, (string)$this->getNetwork()['id']],
					[Reference::COMMUNITY, (string)$this->getNetworkOther()['id']],
				],
				'organic' => NULL,
				'membership' => FALSE,
				'active' => FALSE,
				'productPrice' => 3.0 + $structureId / 100,
				'productAge' => 10,
				'itemPrice' => NULL,
				'itemQuantity' => NULL,
				'forecastPrice' => NULL,
			];
		}

		$getAreas = function(string $date) use($rows): array {

			$stats = ['farms' => count($rows), 'rows' => 0, 'dropped' => 0, 'declaredOnly' => 0, 'observedOnly' => 0, 'both' => 0];

			$cReference = new \ReflectionMethod(ReferenceLib::class, 'aggregate')->invokeArgs(NULL, [$date, $rows, &$stats]);

			$areas = [];

			foreach($cReference as $eReference) {
				if($eReference['organic'] === Reference::ALL) {
					$areas[] = $eReference['level'].'|'.$eReference['area'];
				}
			}

			sort($areas);

			return $areas;

		};

		$this->assertEquals([], $getAreas($dateOff), 'hors de la saison générale, rien n\'est publié');

		$this->update($eQuotation, self::ADMIN, [$monthOff]);

		$this->assertEquals([Reference::COMMUNITY.'|'.$this->getNetwork()['id']], $getAreas($dateOff), 'dans la saison de G7, le prix est publié pour G7 seul, ni au national ni pour G3');

		// Dans la saison générale, hors de celle du réseau : publié partout sauf pour G7.
		$areas = $getAreas($dateIn);

		$this->assertTrue(in_array(Reference::COUNTRY.'|FR', $areas, TRUE) and in_array(Reference::COMMUNITY.'|'.$this->getNetworkOther()['id'], $areas, TRUE), 'le national et G3 suivent la saison générale');
		$this->assertFalse(in_array(Reference::COMMUNITY.'|'.$this->getNetwork()['id'], $areas, TRUE), 'G7 suit la sienne');

	}

	public function testExcludeKeepsSeason(): void {

		$eQuotation = $this->getGeneral();

		if($this->assertDecorPresent($eQuotation->notEmpty(), 'une cotation générale active de G7, de saison partielle') === FALSE) {
			return;
		}

		$monthOff = $this->getMonthOff($eQuotation);

		// Sans saison : éteindre écrit la ligne, rallumer la retire.
		$this->exclude($eQuotation, FALSE);
		$this->assertEquals([TRUE, NULL], $this->getLine($eQuotation), 'éteinte sans saison');
		$this->assertTrue(array_key_exists($eQuotation['id'], CommunityLib::getExclusions($this->getNetwork())), 'et lue éteinte');

		$this->exclude($eQuotation, TRUE);
		$this->assertEquals(NULL, $this->getLine($eQuotation), 'rallumée, la ligne n\'a plus rien à dire');

		// Avec une saison : éteindre et rallumer la gardent.
		$this->update($eQuotation, self::ADMIN, [$monthOff]);
		$this->assertFalse(array_key_exists($eQuotation['id'], CommunityLib::getExclusions($this->getNetwork())), 'une ligne de saison seule n\'éteint pas la cotation');

		$this->exclude($eQuotation, FALSE);
		$this->assertEquals([TRUE, [$monthOff]], $this->getLine($eQuotation), 'éteinte, elle garde la saison du réseau');

		$this->exclude($eQuotation, FALSE);
		$this->assertEquals(1, CommunityQuotation::model()->whereCommunity($this->getNetwork())->whereQuotation($eQuotation)->count(), 'éteinte deux fois, une seule ligne');

		$this->exclude($eQuotation, TRUE);
		$this->assertEquals([FALSE, [$monthOff]], $this->getLine($eQuotation), 'rallumée aussi');

		// Éteinte, puis saison générale remise : la ligne reste pour l'extinction seule.
		$this->exclude($eQuotation, FALSE);
		$this->update($eQuotation, self::ADMIN, $eQuotation['seasonMonths']);
		$this->assertEquals([TRUE, NULL], $this->getLine($eQuotation), 'la saison générale remise sur une cotation éteinte retire la saison et garde l\'extinction');

		$this->exclude($eQuotation, TRUE);
		$this->assertEquals(NULL, $this->getLine($eQuotation), 'et rallumée, la ligne disparait');

	}

	public function testGeneralSeasonRemovesNetworkSeason(): void {

		$eQuotation = $this->getGeneral();

		if($this->assertDecorPresent($eQuotation->notEmpty(), 'une cotation générale active de G7, de saison partielle') === FALSE) {
			return;
		}

		$this->update($eQuotation, self::ADMIN, [$this->getMonthOff($eQuotation)]);
		$this->assertTrue($this->getLine($eQuotation) !== NULL, 'le témoin : la saison du réseau est écrite');

		// Les mois de la mercuriale générale, dans le désordre et avec un doublon, comme un envoi les porterait.
		[$action] = $this->update($eQuotation, self::ADMIN, array_merge(array_reverse($eQuotation['seasonMonths']), [$eQuotation['seasonMonths'][0]]));

		$this->assertEquals(\ReloadAction::class, $action, 'l\'envoi passe');
		$this->assertEquals(NULL, $this->getLine($eQuotation), 'les mois de la mercuriale générale retirent la saison du réseau, et la ligne avec elle');

		$eQuotationCatalog = CommunityLib::getCatalog($this->getNetwork(), $eQuotation)->first();
		$this->assertEquals([FALSE, $eQuotation['seasonMonths']], [$eQuotationCatalog['seasonOwn'], $eQuotationCatalog['seasonMonths']], 'l\'onglet relit la saison générale');

		// Le même envoi sans ligne n'en crée pas.
		$this->update($eQuotation, self::ADMIN, $eQuotation['seasonMonths']);
		$this->assertEquals(NULL, $this->getLine($eQuotation), 'aucune ligne pour une saison égale à la générale');

	}

}
?>
