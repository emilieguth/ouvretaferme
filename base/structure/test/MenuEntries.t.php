<?php
namespace structure;

/**
 * Le menu rend ce que `MenuLib` dit ouvert, et le lire là plutôt que de le recalculer ne change rien au
 * rendu. Les conditions de droit et d'ouverture des univers, des onglets et de leurs sous-entrées ont
 * quitté `MenuUi` pour `MenuLib` (lot L42b du tableau de bord) : ce test tient l'empreinte de ce que le
 * menu rendait avant ce déplacement, et la compare à ce qu'il rend aujourd'hui.
 *
 * Une empreinte par structure du décor et par profil : le rendu de `getMainTabs()` tel que le gabarit
 * le demande (univers nommés, groupe Bureau, ce qui fait aussi le panneau du téléphone), puis sans
 * univers nommés sur chaque onglet de `NAVS`, pour que le fil d'Ariane lise les sous-entrées de chacun.
 *
 * Les profils sont les membres de la structure, puis un membre fabriqué par jeu de droits de `ROLES`,
 * injecté dans le cache de `MemberLib` comme le fait `AccessSectionTest` : F3 n'a aucun membre, et
 * les membres du décor ne couvrent pas chaque droit que le menu interroge. Aucune écriture en base.
 *
 * Une empreinte qui change dit qu'un rendu a changé, sans dire lequel. Pour le voir, comparer le rendu
 * de la structure et du profil nommés avant et après le diff, dans `getRender()`.
 *
 * Lancement : dev/test package=structure file=MenuEntries
 */
class MenuEntriesTest extends \Test {

	const STRUCTURES = [
		FixtureLib::F1 => 'F1',
		FixtureLib::F2 => 'F2',
		FixtureLib::F3 => 'F3',
		FixtureLib::A1 => 'A1',
		FixtureLib::B1 => 'B1',
	];

	/**
	 * Un onglet par menu qui a des sous-entrées, avec l'une d'elles, et deux onglets sans sous-entrée.
	 */
	const NAVS = [
		['planning', NULL],
		['cultivation', 'series'],
		['analyze-production', 'cultivation'],
		['selling', 'sale'],
		['communications', 'website'],
		['analyze-commercialisation', 'sales'],
		['accounting', 'operations'],
		['structure', 'general'],
		['feature', 'settings-production'],
		['data', 'export'],
	];

	/**
	 * Les jeux de droits fabriqués, un par question que le menu pose au rôle.
	 */
	const ROLES = [
		'admin' => ['admin' => TRUE, 'planning' => Role::FULL, 'selling' => TRUE, 'accounting' => Role::FULL, 'productionAnalyze' => TRUE, 'commercialisationAnalyze' => TRUE, 'accountingAnalyze' => TRUE],
		'planning-full' => ['planning' => Role::FULL],
		'planning-limited' => ['planning' => Role::LIMITED],
		'selling' => ['selling' => TRUE],
		'accounting-full' => ['accounting' => Role::FULL],
		'accounting-limited' => ['accounting' => Role::LIMITED],
		'accounting-analyze' => ['accountingAnalyze' => TRUE],
		'production-observe' => ['productionAnalyze' => TRUE, 'productionObserve' => TRUE],
		'commercialisation-analyze' => ['commercialisationAnalyze' => TRUE],
		'none' => [],
	];

	/**
	 * Prises avant le déplacement des conditions dans `MenuLib`, le 15/10, sur le décor tel que
	 * `FixtureLib::DECOR` le décrit, et reprises le 17/10 quand la colonne de l'AMAP a laissé place
	 * aux menus de son bandeau (`MenuLib::getAmapGroupMenus()`) : rendues avant et après sur les mêmes
	 * `NAVS`, elles ne diffèrent que pour trois profils de A1, ceux dont la colonne portait l'AMAP.
	 * Reprises toutes le 17/10 au retrait des raccourcis et des nombres (L49) : le rendu ne porte plus
	 * `getEntries()`, et le groupe Bureau n'a plus que ses entrées `data-home-nav` et l'emplacement
	 * de « Les nouveautés ».
	 * Reprises le 18/10 pour les administrateurs de F1, F2 et F3, qui gagnent l'entrée « Fonctionnalités » de la
	 * catégorie Général (lot 5-fonctionnalites de la RH).
	 * Reprise le 18/10 pour l'administrateur de B1, qui gagne l'onglet Données et ses intégrations sans
	 * identité légale (`MenuDataTest`).
	 * Reprises le 18/10 pour les profils qui voient la section des réglages à la plume, renommée
	 * « Modules » (lot 5-fonctionnalites de la RH).
	 * Reprises le 29/10 pour les administrateurs et les profils de la comptabilité, après deux renommages
	 * de l'amont : le lien des circuits courts mène à `/local/listing`, et le logo de la facturation
	 * électronique se sert sous `/static/main/`. Les vues des membres sont depuis fixées aux défauts
	 * du schéma (`resetViews()`).
	 * Reprises le 31/10 pour les profils qui voient « Nouveau planning » : son badge « beta » devient le
	 * cachet « Bêta » (`FeatureUi::getBetaStamp()`).
	 * Reprises le 13/11 pour tous les profils : au téléphone la feuille d'un secteur porte sa croix de
	 * fermeture, et chaque entrée un libellé long et un libellé court.
	 * Reprises le 15/11 pour tous les profils : l'onglet « Équipe » quitte les paramètres pour le
	 * groupe Bureau, et sort de `NAVS`.
	 * Reprises le 15/11 pour tous les profils sauf `F1/decor.f1.admin@example.org` : l'entrée « Abonnement »
	 * quitte les paramètres, que le rendu force pour chaque profil (`getRender()`). Celle du membre
	 * administrateur du décor de F1, déjà rouge sur l'amont, n'est pas reprise, pour ne pas y enfouir une
	 * dérive qui n'est pas celle du menu.
	 * Reprises le 07/12 pour 42 profils, après sept changements voulus du menu que personne n'avait reportés ici : le
	 * chevron des onglets retiré (26ab891213, le seul qui touche tous les profils), l'essai des AMAP ouvert puis retiré
	 * (154c96664d, 421185dea3), la Copie d'hier dans Données (40c4890173, 474b18ffad), les Abonnements (12db0af510) et
	 * les entrées du jeu de Noël retirées (76d4880eba). La dérive de l'administrateur de F1 était l'exercice que Redis
	 * garde pour son compte : le rendu se prend désormais sans les vues gardées (`resetViewsCached()`).
	 * Clé : `<structure>/<profil>`, le profil étant l'adresse d'un membre ou un jeu de `ROLES`.
	 */
	const FINGERPRINTS = [
		'F1/decor.f1.admin@example.org' => '82077f2241ecd6b82ad1e1e6da5ee953',
		'F1/decor.f1.planning@example.org' => 'f0ef78ed78cb9c76b2bf08459426a198',
		'F1/decor.f1.comptable@example.org' => '4a051877012ba2084ef038734e6c0954',
		'F1/decor.f1.observateur@example.org' => 'cc4d0433fabfd7f67db7a9c03346aa50',
		'F1/admin' => '82077f2241ecd6b82ad1e1e6da5ee953',
		'F1/planning-full' => 'f0ef78ed78cb9c76b2bf08459426a198',
		'F1/planning-limited' => 'f0ef78ed78cb9c76b2bf08459426a198',
		'F1/selling' => '9c38e7b24e5869abf6c9a8ee441120e9',
		'F1/accounting-full' => '4a051877012ba2084ef038734e6c0954',
		'F1/accounting-limited' => 'b00133fd73d578f8da99f7cd196f436a',
		'F1/accounting-analyze' => '8ec9e3be39dd0544ce33aba2450bdbae',
		'F1/production-observe' => 'cc4d0433fabfd7f67db7a9c03346aa50',
		'F1/commercialisation-analyze' => 'bf96228cb79ef4f78144e9970e01c810',
		'F1/none' => '2924984b2a6596d50073a0171bd8b2b7',
		'F2/decor.f2.admin@example.org' => 'f7a0ea8352ac63df0ad9242bf4fa27b1',
		'F2/admin' => 'f7a0ea8352ac63df0ad9242bf4fa27b1',
		'F2/planning-full' => 'c592eae3411ad02907f5b31836c3d1a6',
		'F2/planning-limited' => 'c592eae3411ad02907f5b31836c3d1a6',
		'F2/selling' => '85231366b42892a5a96f32c8e181e73d',
		'F2/accounting-full' => '516b727e23c54e61f4434594b1edb447',
		'F2/accounting-limited' => 'e17e07915d02434cc3d757728e34be00',
		'F2/accounting-analyze' => '95a30ea5421bca6506bb9f267df02258',
		'F2/production-observe' => '496988ecceb670897eac9d941c5ccffa',
		'F2/commercialisation-analyze' => '1fed8e306a170d898507642aa690525a',
		'F2/none' => '94d8253fb233ee679b6eb252045b3ce3',
		'F3/admin' => '303f86444e2a56530777d9493625222e',
		'F3/planning-full' => '4c0fbc78bd8fd07578c75b4e52dc4954',
		'F3/planning-limited' => '4c0fbc78bd8fd07578c75b4e52dc4954',
		'F3/selling' => '2cf88d1e22867336882455f7ada72763',
		'F3/accounting-full' => 'e8ca5ec3cb64ee7fa735e8e027e4b2b8',
		'F3/accounting-limited' => 'f8ede008959a415d99a39d5ff825fe13',
		'F3/accounting-analyze' => 'bd29c366c8c124494dd5421ff8e240ec',
		'F3/production-observe' => 'cacef50c95aaba7cb081b544507bce39',
		'F3/commercialisation-analyze' => '0761adb342dd93e553b357ba761b8bf9',
		'F3/none' => '57ce804960fe62045c4cb9e79b446b3d',
		'A1/decor.a1.referent@example.org' => 'b069a1658985d5f59bec3121abd5d0e4',
		'A1/admin' => 'e3d5b2f8c61dc521e032f6f8ded6e6f0',
		'A1/planning-full' => 'b069a1658985d5f59bec3121abd5d0e4',
		'A1/planning-limited' => 'b069a1658985d5f59bec3121abd5d0e4',
		'A1/selling' => '8347ddbab3862a421207333126c711d2',
		'A1/accounting-full' => '08475f92d671a6beaa0b394f941d4e3d',
		'A1/accounting-limited' => '08475f92d671a6beaa0b394f941d4e3d',
		'A1/accounting-analyze' => 'b069a1658985d5f59bec3121abd5d0e4',
		'A1/production-observe' => '12254bd837b7771ffd6869fc9045fadd',
		'A1/commercialisation-analyze' => 'e0671020ed497065bcf7e6bb57fe043b',
		'A1/none' => 'b069a1658985d5f59bec3121abd5d0e4',
		'B1/admin' => '229069156cf942bdaf1a4d87ba2f1ade',
		'B1/planning-full' => '373fe196dbb52a794dd4a1664d40f8bc',
		'B1/planning-limited' => '373fe196dbb52a794dd4a1664d40f8bc',
		'B1/selling' => 'bf092b8e3351316bb2f035ba8b8f148c',
		'B1/accounting-full' => '8b43a2b269a0245c3d1e784336047691',
		'B1/accounting-limited' => '12257490a48c88baa39be797d901d77c',
		'B1/accounting-analyze' => '373fe196dbb52a794dd4a1664d40f8bc',
		'B1/production-observe' => '7bd47d88c78701703f618e867b44dc4e',
		'B1/commercialisation-analyze' => '280e73c7c65ec42f6d043afbb52a8db4',
		'B1/none' => '373fe196dbb52a794dd4a1664d40f8bc',
	];

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;
	private array $viewsCachedInitial;

	private int $userFabricated = 930000;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();
		$this->viewsCachedInitial = self::getViewsCache()->getValue();

	}

	public function finalize(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		self::getViewsCache()->setValue(NULL, $this->viewsCachedInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function testRenderIsUnchanged(): void {

		$eMemberTemplate = Member::model()
			->select(Member::getSelection())
			->whereStructure(FixtureLib::F1)
			->whereStatus(Member::IN)
			->sort(['id' => SORT_ASC])
			->get();

		if($this->assertDecorPresent($eMemberTemplate->notEmpty(), 'un membre de F1, dont les membres fabriqués reprennent les vues') === FALSE) {
			return;
		}

		$found = [];

		foreach(self::STRUCTURES as $structureId => $code) {

			// Les ateliers ouvrent les relevés de prix (`acceptQuotation()`), et leur cache de 24 h survit à
			// l'annulation d'un test qui en a écrit sur le décor : le menu les relit dans la table.
			ProductionLib::deleteCache(new Structure(['id' => $structureId]));

			foreach($this->getMembers($structureId) as $email => $eUser) {
				\user\ConnectionLib::setOnline($eUser);
				MemberLib::clearCache();
				self::resetViews(MemberLib::getOnline());
				self::resetViewsCached($structureId);
				$found[$code.'/'.$email] = md5($this->getRender($structureId));
			}

			foreach(self::ROLES as $name => $role) {
				$this->connectAs($eMemberTemplate, $structureId, $role);
				self::resetViewsCached($structureId);
				$found[$code.'/'.$name] = md5($this->getRender($structureId));
			}

		}

		$changed = array_keys(array_diff_assoc($found, self::FINGERPRINTS));
		$missing = array_keys(array_diff_key(self::FINGERPRINTS, $found));

		$this->assertEquals([], $changed, 'le menu ne rend plus la même chose pour '.implode(', ', array_map(fn(string $key) => $key.' ('.$found[$key].')', $changed)));
		$this->assertEquals([], $missing, 'profils de l\'empreinte qui ne sont plus rendus, à retirer de FINGERPRINTS s\'ils ont quitté le décor : '.implode(', ', $missing));

	}

	/**
	 * La structure est relue à chaque rendu : le menu y pose l'exercice qu'il affiche.
	 */
	public function getRender(int $structureId): string {

		$eStructure = $this->getStructure($structureId);

		$sections = ['home', 'production', 'commercialisation', 'accounting', 'settings'];

		$h = new MenuUi()->getMainTabs(
			$eStructure,
			NULL,
			NULL,
			array_combine($sections, $sections),
			array_fill_keys($sections, ''),
			'<div>home</div>'
		);

		foreach(self::NAVS as [$nav, $subNav]) {
			$h .= "\n".new MenuUi()->getMainTabs($this->getStructure($structureId), $nav, $subNav);
		}

		// La version d'une image change à chaque requête en dev : elle n'est pas le menu.
		return preg_replace('#(/static/[^"?]+)\?[0-9]+#', '$1', $h);

	}

	/**
	 * Sans migration : ce test ne fait que lire, et `connectDatabase()` migre par défaut la base qu'il
	 * ouvre. Une structure sans comptabilité n'a pas de base à ouvrir, et le menu n'en lit rien.
	 */
	private function getStructure(int $structureId): Structure {

		$eStructure = StructureLib::getById($structureId);

		if($eStructure->hasAccounting()) {
			StructureLib::connectDatabase($eStructure, migrate: FALSE);
		} else {
			Structure::setConnected($eStructure);
		}

		return $eStructure;

	}

	/**
	 * @return array [adresse => utilisateur]
	 */
	private function getMembers(int $structureId): array {

		$cMember = Member::model()
			->select([
				'user' => ['email']
			])
			->whereStructure($structureId)
			->whereStatus(Member::IN)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$members = [];

		foreach($cMember as $eMember) {
			$members[$eMember['user']['email']] = $eMember['user'];
		}

		return $members;

	}

	private function connectAs(Member $eMemberTemplate, int $structureId, array $role): void {

		$eUser = new \user\User(['id' => $this->userFabricated++]);
		\user\ConnectionLib::setOnline($eUser);

		$eMember = clone $eMemberTemplate;
		self::resetViews(new \Collection([$eMember]));
		$eMember['structure'] = new Structure(['id' => $structureId]);
		$eMember['role'] = new Role($role + [
			'admin' => FALSE,
			'planning' => Role::DENIED,
			'selling' => FALSE,
			'productionAnalyze' => FALSE,
			'productionObserve' => FALSE,
			'productionExport' => FALSE,
			'commercialisationAnalyze' => FALSE,
			'accounting' => Role::DENIED,
			'accountingAnalyze' => FALSE,
			'sections' => Role::ALL,
		]);

		MemberLib::clearCache();

		self::getMemberCache()->setValue(NULL, [
			$eUser['id'] => new \Collection([$structureId => $eMember]),
		]);

	}

	/**
	 * Les vues d'un membre changent à chaque écran qu'il ouvre, et une adresse du menu peut en dépendre :
	 * une recette jouée sous un compte du décor déplacerait sinon les empreintes.
	 * Le rendu se prend donc sur les défauts du schéma, quelles que soient les vues en base.
	 */
	private static function resetViews(\Collection $cMember): void {

		$properties = array_filter(Member::model()->getProperties(), fn(string $property) => str_starts_with($property, 'view'));

		foreach($cMember as $eMember) {
			foreach($properties as $property) {
				$eMember[$property] = Member::model()->getDefaultValue($property);
			}
		}

	}

	/**
	 * Les vues que Redis garde par structure et par compte (`MemberLib::VIEWS_CACHED`) ne sont pas sur le membre, et
	 * `resetViews()` ne les atteint pas : l'exercice que le menu de la comptabilité affiche se lit dans
	 * `viewAccountingYear`, que toute visite de la comptabilité de F1 sous un compte du décor écrit. Le rendu se prend
	 * sans elles, comme pour un compte qui n'a encore rien choisi, en vidant leur mémo du processus pour le compte
	 * connecté : Redis n'est ni lu ni écrit.
	 */
	private static function resetViewsCached(int $structureId): void {

		$views = self::getViewsCache()->getValue();
		$views[new \ReflectionMethod(MemberLib::class, 'getViewsCachedKey')->invoke(NULL, $structureId, \user\ConnectionLib::getOnline()['id'])] = [];

		self::getViewsCache()->setValue(NULL, $views);

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(MemberLib::class, 'cMemberOnline');
	}

	private static function getViewsCache(): \ReflectionProperty {
		return new \ReflectionProperty(MemberLib::class, 'viewsCached');
	}

}
?>
