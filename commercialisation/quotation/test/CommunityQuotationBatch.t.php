<?php
namespace quotation;

/**
 * La sélection de masse de l'onglet Cotations d'un réseau : la saison des cotations cochées
 * (`community:updateSeasonCollection`, `community:doUpdateSeasonCollection`) et leur suppression
 * (`community:doDeleteQuotationCollection`).
 *
 * Ce qui est tenu ici :
 *
 *   - une saison donnée à une sélection mêlée s'écrit sur la cotation du réseau elle-même et dans la ligne
 *     du réseau pour une cotation générale, qui n'en garde aucune quand la saison égale la générale ;
 *   - le panneau coche la saison commune aux cotations cochées, aucun mois quand elles diffèrent ;
 *   - la suppression d'une sélection mêlée ne retire que les cotations du réseau ;
 *   - un identifiant d'un autre réseau ou forgé refuse toute la sélection, sans rien écrire ;
 *   - un membre du réseau qui ne l'administre pas ne règle ni ne supprime rien.
 *
 * Le réseau est G7 de `structure\FixtureLib`, comme `CommunityQuotationSeasonTest`, G3 sert d'autre réseau.
 * Les deux cotations générales se posent dans la transaction (`QuotationBaseFixture`), puis se relisent
 * par le catalogue de G7, qui dit qu'aucune filière désactivée ne les verrouille. Tout s'écrit dans la
 * transaction de chaque méthode, annulée à la fin.
 *
 * Lancement : dev/test package=quotation file=CommunityQuotationBatch
 */
class CommunityQuotationBatchTest extends ResponseRouteTest {

	const ADMIN = 'decor.g7.admin@example.org';

	/** Membre de G3, que `addMember()` fait entrer dans G7 sans l'administrer. */
	const MEMBER = 'decor.f1.admin@example.org';

	const UPDATE = 'quotation/community:updateSeasonCollection';

	const DO_UPDATE = 'quotation/community:doUpdateSeasonCollection';

	const DO_DELETE = 'quotation/community:doDeleteQuotationCollection';

	protected function getNetwork(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G7);
	}

	private function getNetworkOther(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::G3);
	}

	/**
	 * Deux cotations générales de saisons partielles et différentes, posées dans la transaction et relues
	 * par le catalogue de G7, qui n'en rend que ce qu'aucune filière désactivée ne verrouille.
	 */
	private function getGenerals(): \Collection {

		$cQuotation = new \Collection();

		foreach(['zzTest générale de mai à octobre' => [5, 6, 7, 8, 9, 10], 'zzTest générale de mars à mai' => [3, 4, 5]] as $name => $seasonMonths) {
			$eQuotation = $this->createQuotationBase($name, $seasonMonths);
			$cQuotation[$eQuotation['id']] = $eQuotation;
		}

		return CommunityLib::getCatalog($this->getNetwork())
			->find(fn(Quotation $eQuotation) => (
				$cQuotation->offsetExists($eQuotation['id']) and
				$eQuotation['locked'] === FALSE
			), preserveKeys: FALSE);

	}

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

	private function ids(array $quotations): array {
		return array_map(fn(Quotation $eQuotation) => (string)$eQuotation['id'], $quotations);
	}

	private function updateSeason(array $quotations, array $months, string $email = self::ADMIN): array {

		return $this->callRoute('POST', self::DO_UPDATE, $this->getUser($email), post: [
			'id' => (string)$this->getNetwork()['id'],
			'ids' => $this->ids($quotations),
			'seasonMonths' => array_merge([''], array_map(strval(...), $months)),
		]);

	}

	private function delete(array $quotations, string $email = self::ADMIN): array {

		return $this->callRoute('POST', self::DO_DELETE, $this->getUser($email), post: [
			'id' => (string)$this->getNetwork()['id'],
			'ids' => $this->ids($quotations),
		]);

	}

	/**
	 * La saison que le réseau a donnée à une cotation générale, NULL sans ligne ou sans saison.
	 */
	private function getLineSeason(Quotation $eQuotation): ?array {

		$eCommunityQuotation = CommunityQuotation::model()
			->select(['seasonMonths'])
			->whereCommunity($this->getNetwork())
			->whereQuotation($eQuotation)
			->get();

		return $eCommunityQuotation->empty() ? NULL : $eCommunityQuotation['seasonMonths'];

	}

	/**
	 * `[statut, saison]` de la cotation elle-même.
	 */
	private function readQuotation(Quotation $eQuotation): array {

		$eQuotation = Quotation::model()
			->select(['status', 'seasonMonths'])
			->whereId($eQuotation)
			->get();

		return [$eQuotation['status'], $eQuotation['seasonMonths']];

	}

	/**
	 * Un mois qui n'est dans la saison générale d'aucune des deux cotations, sinon le premier hors de la première.
	 */
	private function getMonthOff(Quotation $eQuotationFirst, Quotation $eQuotationSecond): int {

		$months = array_diff(range(1, 12), $eQuotationFirst['seasonMonths'], $eQuotationSecond['seasonMonths']);

		return ($months !== []) ? array_values($months)[0] : array_values(array_diff(range(1, 12), $eQuotationFirst['seasonMonths']))[0];

	}

	/**
	 * Fait entrer le membre dans G7 sous le rôle de simple membre.
	 */
	private function addMember(): bool {

		$eRole = \structure\RoleLib::getOne($this->getNetwork(), 'member');
		$eUser = $this->getUser(self::MEMBER);

		if($this->assertDecorPresent($eRole->notEmpty() and $eUser->notEmpty(), 'le rôle de simple membre de G7 et le compte '.self::MEMBER) === FALSE) {
			return FALSE;
		}

		// Hors build(), dispense des .t.php : son étape known refuserait un rôle d'une autre structure, et $eRole est lu sur G7 juste au-dessus
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->getNetwork(),
			'role' => $eRole,
			'status' => \structure\Member::IN
		]));

		$this->forgetMemoization();

		return TRUE;

	}

	public function testSeasonOnMixedSelection(): void {

		$cQuotationGeneral = $this->getGenerals();

		if($this->assertDecorPresent($cQuotationGeneral->count() === 2, 'deux cotations générales actives de G7, de saisons partielles et différentes') === FALSE) {
			return;
		}

		[$eQuotationFirst, $eQuotationSecond] = [$cQuotationGeneral[0], $cQuotationGeneral[1]];
		$eQuotationOwn = $this->createNetworkQuotation($this->getNetwork(), 'zzTest sélection, saison du réseau');

		$monthOff = $this->getMonthOff($eQuotationFirst, $eQuotationSecond);
		$selection = [$eQuotationFirst, $eQuotationSecond, $eQuotationOwn];

		[$action, $data] = $this->callRoute('GET', self::UPDATE, $this->getUser(self::ADMIN), get: ['id' => (string)$this->getNetwork()['id'], 'ids' => $this->ids($selection)]);

		$this->assertEquals(\ViewAction::class, $action, 'le panneau s\'ouvre sur la sélection');
		$this->assertEquals(3, $data->cQuotation->count(), 'avec ses trois cotations');
		$this->assertEquals([], $data->seasonMonths, 'des saisons différentes ne cochent aucun mois');

		[$action] = $this->updateSeason($selection, [$monthOff]);

		$this->assertEquals(\ReloadAction::class, $action, 'la saison de la sélection est enregistrée');
		$this->assertEquals([Quotation::ACTIVE, [$monthOff]], $this->readQuotation($eQuotationOwn), 'la cotation du réseau prend la saison pour elle-même');
		$this->assertEquals([$monthOff], $this->getLineSeason($eQuotationFirst), 'la première cotation générale la prend pour le réseau');
		$this->assertEquals([$monthOff], $this->getLineSeason($eQuotationSecond), 'la seconde aussi');
		$this->assertEquals([Quotation::ACTIVE, $eQuotationFirst['seasonMonths']], $this->readQuotation($eQuotationFirst), 'la cotation générale garde sa saison générale');

		[, $data] = $this->callRoute('GET', self::UPDATE, $this->getUser(self::ADMIN), get: ['id' => (string)$this->getNetwork()['id'], 'ids' => $this->ids($selection)]);

		$this->assertEquals([$monthOff], $data->seasonMonths, 'une saison commune coche ses mois dans le panneau');

		// La saison générale de la première, donnée à elle et à la cotation du réseau.
		[$action] = $this->updateSeason([$eQuotationFirst, $eQuotationOwn], $eQuotationFirst['seasonMonths']);

		$this->assertEquals(\ReloadAction::class, $action, 'la seconde saison est enregistrée');
		$this->assertEquals(NULL, $this->getLineSeason($eQuotationFirst), 'la cotation générale qui retrouve sa saison générale n\'en garde aucune pour le réseau');
		$this->assertEquals([Quotation::ACTIVE, $eQuotationFirst['seasonMonths']], $this->readQuotation($eQuotationOwn), 'la cotation du réseau prend les mêmes mois');
		$this->assertEquals([$monthOff], $this->getLineSeason($eQuotationSecond), 'la cotation hors de la sélection garde la saison du réseau');

		$this->assertEquals([\FailAction::class, 'Quotation::seasonMonths.empty'], $this->updateSeason($selection, []), 'aucun mois coché est refusé');
		$this->assertEquals([\FailAction::class, 'CommunityQuotation::seasonMonths.empty'], $this->updateSeason([$eQuotationSecond], []), 'sur une cotation générale seule aussi');
		$this->assertEquals([$monthOff], $this->getLineSeason($eQuotationSecond), 'et rien n\'est écrit');

	}

	public function testDeleteMixedSelection(): void {

		$cQuotationGeneral = $this->getGenerals();

		if($this->assertDecorPresent($cQuotationGeneral->notEmpty(), 'une cotation générale active de G7, de saison partielle') === FALSE) {
			return;
		}

		$eQuotationGeneral = $cQuotationGeneral->first();
		$eQuotationOwn = $this->createNetworkQuotation($this->getNetwork(), 'zzTest sélection, suppression une');
		$eQuotationOwnOther = $this->createNetworkQuotation($this->getNetwork(), 'zzTest sélection, suppression deux');

		$generalBefore = $this->readQuotation($eQuotationGeneral);

		[$action] = $this->delete([$eQuotationGeneral, $eQuotationOwn, $eQuotationOwnOther]);

		$this->assertEquals(\ReloadAction::class, $action, 'la suppression passe');
		$this->assertEquals(Quotation::INACTIVE, $this->readQuotation($eQuotationOwn)[0], 'la première cotation du réseau part');
		$this->assertEquals(Quotation::INACTIVE, $this->readQuotation($eQuotationOwnOther)[0], 'la seconde aussi');
		$this->assertEquals($generalBefore, $this->readQuotation($eQuotationGeneral), 'la cotation générale reste');

		[$action] = $this->delete([$eQuotationGeneral]);

		$this->assertEquals(\NotExpectedAction::class, $action, 'une sélection sans cotation du réseau ne supprime rien');
		$this->assertEquals($generalBefore, $this->readQuotation($eQuotationGeneral), 'et la cotation générale ne change pas');

	}

	public function testForeignQuotationIsRefused(): void {

		$eQuotationOwn = $this->createNetworkQuotation($this->getNetwork(), 'zzTest sélection, la sienne');
		$eQuotationOther = $this->createNetworkQuotation($this->getNetworkOther(), 'zzTest sélection, autre réseau');
		$eQuotationForged = new Quotation(['id' => (int)Quotation::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'] + 1000]);

		$before = [$this->readQuotation($eQuotationOwn), $this->readQuotation($eQuotationOther)];

		foreach([
			'une cotation d\'un autre réseau' => $eQuotationOther,
			'un identifiant forgé' => $eQuotationForged,
		] as $case => $eQuotationForeign) {

			$this->assertEquals(\NotExpectedAction::class, $this->updateSeason([$eQuotationOwn, $eQuotationForeign], [3])[0], $case.' refuse la saison de toute la sélection');
			$this->assertEquals(\NotExpectedAction::class, $this->delete([$eQuotationOwn, $eQuotationForeign])[0], $case.' refuse la suppression de toute la sélection');

			[$action] = $this->callRoute('GET', self::UPDATE, $this->getUser(self::ADMIN), get: ['id' => (string)$this->getNetwork()['id'], 'ids' => $this->ids([$eQuotationOwn, $eQuotationForeign])]);
			$this->assertEquals(\NotExpectedAction::class, $action, $case.' n\'ouvre pas le panneau');

		}

		$this->assertEquals($before, [$this->readQuotation($eQuotationOwn), $this->readQuotation($eQuotationOther)], 'aucune des deux cotations ne change');

		$this->assertEquals(\NotExpectedAction::class, $this->delete([])[0], 'une sélection vide est refusée');

	}

	public function testMemberWithoutRightIsRefused(): void {

		if($this->addMember() === FALSE) {
			return;
		}

		$eQuotationOwn = $this->createNetworkQuotation($this->getNetwork(), 'zzTest sélection, membre sans droit');
		$before = $this->readQuotation($eQuotationOwn);

		$this->assertEquals(\NotAllowedAction::class, $this->updateSeason([$eQuotationOwn], [3], self::MEMBER)[0], 'un simple membre ne règle pas la saison');
		$this->assertEquals(\NotAllowedAction::class, $this->delete([$eQuotationOwn], self::MEMBER)[0], 'ni ne supprime');

		[$action] = $this->callRoute('GET', self::UPDATE, $this->getUser(self::MEMBER), get: ['id' => (string)$this->getNetwork()['id'], 'ids' => $this->ids([$eQuotationOwn])]);
		$this->assertEquals(\NotAllowedAction::class, $action, 'ni n\'ouvre le panneau');

		$this->assertEquals($before, $this->readQuotation($eQuotationOwn), 'la cotation ne change pas');

	}

}
?>
