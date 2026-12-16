<?php
namespace main;

/**
 * Les structures de l'accueil `/` d'un compte connecté : celles qu'il voit, celle qui tient lieu
 * d'accueil quand il n'en a qu'une, et ses favorites.
 *
 * Deux routes les préparent, l'accueil et l'action qui met ou retire un favori, laquelle redessine
 * le bloc des structures : une seule méthode prépare la donnée des deux.
 */
class HomeLib {

	use \Notifiable;

	/**
	 * Lit `eUserOnline`, `ccStructureUser` et `nStructureUser`, que `PageLib::common()` pose.
	 *
	 * Chaque structure présentée en grand ouvre sa base. Tout ce qu'elle montre se lit donc pendant
	 * son tour, par `loadStructure()` : au tour suivant, les tables de structure désignent une autre base.
	 */
	public static function load(\stdClass $data): void {

		// La carte d'une AMAP n'offre rien à qui n'en est pas gestionnaire : sa porte est l'écran AMAP
		// de la ferme qui la livre, dont l'adresse ne se déduit pas de l'AMAP. Elle se prépare ici, en
		// une requête pour toutes les icônes, et se lit dans `HomeUi::getAppUrl()`.
		$cStructureAmap = $data->ccStructureUser->get(\structure\Structure::AMAP, new \Collection());
		$cStructureProducer = $data->ccStructureUser->get(\structure\Structure::PRODUCER, new \Collection());

		foreach($cStructureAmap as $eStructureAmap) {
			$eStructureAmap['urlAmap'] = NULL;
		}

		// Les AMAP et les fermes sont celles des adhésions du compte
		$farmByAmap = \structure\StructureLib::getFarmByAmap($cStructureAmap, $cStructureProducer);

		foreach($farmByAmap as $amap => $producer) {
			$cStructureAmap[$amap]['urlAmap'] = \amap\ListUi::url($cStructureProducer[$producer]);
		}

		$isProfessional = (
			$data->eUserOnline->isProducer() or
			$data->eUserOnline->isConsultant() or
			$data->eUserOnline->isTeacher()
		);

		if($isProfessional) {
			$data->ccStructureHome = $data->ccStructureUser;
		} else {

			$data->ccStructureHome = new \Collection();
			$data->ccStructureHome->setDepth(2);

			if($cStructureAmap->notEmpty()) {
				$data->ccStructureHome[\structure\Structure::AMAP] = $cStructureAmap;
			}

		}

		$data->hasHomeStructures = ($isProfessional or $data->ccStructureHome->notEmpty());

		// Les copies de formation du compte se rangent avec ses structures, quel que soit son profil : la copie se
		// donne à un compte, pas à une structure. Une installation sans le package qui les fait recevoir n'en a pas.
		$data->cRequestCopy = self::notify('getHomeCopyRequests', $data->eUserOnline)[0] ?? new \Collection();

		// Un compte qui ouvre tous les groupes les compte sur son accueil, sans ceux dont il est membre.
		$data->nStructureVisitable = \structure\MemberLib::isVisitorOnline() ?
			\structure\StructureLib::countVisitableByUser($data->eUserOnline) :
			0;

		// Un producteur sans structure arrive sur le parcours de création (`MemberUi::getNoStructures()`).
		$data->isStructureCreate = (
			$data->eUserOnline->isProducer() and
			$data->ccStructureHome->empty() and
			new \structure\Structure()->assertCreate()
		);

		// Un compte qui n'a qu'une ferme la trouve en tête de son accueil, quel que soit son favori.
		$data->eStructureHome = new \structure\Structure();
		$data->cStructureFavorite = new \Collection();
		$data->cStructureFavoriteCopy = new \Collection();
		$data->ccStructureLauncher = new \Collection();

		// Là où un formateur reçoit ses copies de formation, il les reçoit par séries, une par session, sous les mêmes
		// noms : au-delà de trois structures, elles quittent le lanceur pour se ranger par jour de réception (décidé le
		// 2026-11-24). Jusqu'à trois, elles restent des structures comme les autres.
		$data->ccStructureCopy = new \Collection();
		$data->ccStructureCopy->setDepth(2);
		$data->ccStructureCopyRow = new \Collection();
		$data->ccStructureCopyRow->setDepth(2);

		if($data->ccStructureHome->countByDepth(2) > 3) {

			$data->ccStructureCopy = self::notify('getHomeCopies', $data->eUserOnline, $data->ccStructureHome)[0] ?? $data->ccStructureCopy;

			if($data->ccStructureCopy->notEmpty()) {
				$data->ccStructureHome = self::getWithoutCopies($data->ccStructureHome, $data->ccStructureCopy);
			}

		}

		// Jusqu'à trois structures sur l'accueil, toutes celles qui peuvent l'être se présentent en grand,
		// sans favori à régler : le favori ne trie que ce qui ne tient plus en grand (décidé le 2026-11-14).
		$data->hasFavorites = ($data->ccStructureHome->countByDepth(2) > 3);
		$data->hasStructureDemo = (\main\MainSetting::$homeExtrasOpen and OTF_DEMO === FALSE and $cStructureProducer->notEmpty() and $cStructureProducer->count() <= 2);

		if(
			$isProfessional and
			$data->nStructureUser === 1 and
			$cStructureProducer->count() === 1
		) {

			$data->eStructureHome = $cStructureProducer->first();

			self::loadStructure($data->eStructureHome);

			// Les objectifs, sous le droit du bloc « À essayer » du tableau de bord qui propose les mêmes
			// fonctionnalités : en ouvrir une est un geste de qui gère la structure. Ils quittent l'accueil
			// d'une structure qui connaît déjà le logiciel, et restent sur son tableau de bord.
			// Sur le bac à sable, l'accueil s'arrête aux structures (`MainSetting::$homeExtrasOpen`) : les objectifs n'y sont pas.
			$start = (
				\main\MainSetting::$homeExtrasOpen and
				$data->eStructureHome->assertStartedFeatures() and
				$data->eStructureHome->acceptStartedFeaturesHome()
			) ?
				\structure\DashboardLib::load('structure-start', $data->eStructureHome) :
				NULL;
			$data->eStructureHome['startRemaining'] = ($start === NULL) ? [] : $start['remaining'];
			$data->eStructureHome['startOpenable'] = $data->eStructureHome->getStartedFeaturesOpenable();

			return;

		}

		// Les favorites se prennent parmi les structures que l'accueil montre déjà, jamais par une
		// lecture des adhésions : ce que l'hôte ou le profil du compte écarte de l'accueil reste écarté.
		foreach(\structure\StructureLib::sortTypes($data->ccStructureHome) as $type) {

			foreach($data->ccStructureHome[$type] as $eStructure) {

				if($eStructure->acceptFavorite() === FALSE) {
					continue;
				}

				// L'adhésion porte le geste du favori, sur la favorite comme sur l'icône du lanceur.
				$eStructure['eMember'] = $eStructure->getMember();

				if(
					$data->hasFavorites === FALSE or
					$eStructure['eMember']['favorite']
				) {

					self::loadStructure($eStructure);

					$data->cStructureFavorite[$eStructure['id']] = $eStructure;

				}

			}

		}

		// Une copie mise en favori passe en grand comme une autre structure et quitte la rangée de sa série, qui la
		// compte toujours : son geste la ferme avec les autres (décidé le 2026-11-24). Une série toute favorite garde
		// sa tête, sans rangée (`ccStructureCopyRow` vide pour son jour).
		foreach($data->ccStructureCopy as $day => $cStructureCopy) {

			$data->ccStructureCopyRow[$day] = new \Collection();

			foreach($cStructureCopy as $eStructure) {

				if($eStructure['eMember']['favorite']) {

					self::loadStructure($eStructure);

					$data->cStructureFavoriteCopy[$eStructure['id']] = $eStructure;

				} else {
					$data->ccStructureCopyRow[$day][$eStructure['id']] = $eStructure;
				}

			}

		}

		$data->ccStructureLauncher = self::getLauncher($data->ccStructureHome, $data->cStructureFavorite);

	}

	/**
	 * Les structures de l'accueil sans ses copies rangées par série, dans une collection à elle : celle de l'accueil
	 * est celle de l'en-tête quand le compte est professionnel, et le menu du compte liste toutes les structures.
	 */
	private static function getWithoutCopies(\Collection $ccStructureHome, \Collection $ccStructureCopy): \Collection {

		$copies = [];

		foreach($ccStructureCopy as $cStructureCopy) {
			$copies = array_merge($copies, $cStructureCopy->getIds());
		}

		$ccStructureHomeWithout = new \Collection();
		$ccStructureHomeWithout->setDepth(2);

		foreach($ccStructureHome as $type => $cStructure) {

			$cStructureWithout = $cStructure->find(fn(\structure\Structure $eStructure) => in_array($eStructure['id'], $copies, TRUE) === FALSE, clone: FALSE);

			if($cStructureWithout->notEmpty()) {
				$ccStructureHomeWithout[$type] = $cStructureWithout;
			}

		}

		return $ccStructureHomeWithout;

	}

	/**
	 * Le lanceur sous les favorites : les structures de l'accueil sans les favorites, une rangée par type,
	 * dans l'ordre de `StructureLib::sortTypes()`.
	 *
	 * Il se bâtit dans une collection à lui : `ccStructureHome` est celle de l'en-tête quand le compte est
	 * professionnel, et le menu du compte liste toutes les structures, favorites comprises.
	 */
	private static function getLauncher(\Collection $ccStructureHome, \Collection $cStructureFavorite): \Collection {

		$ccStructureLauncher = new \Collection();
		$ccStructureLauncher->setDepth(2);

		foreach(\structure\StructureLib::sortTypes($ccStructureHome) as $type) {

			$cStructure = $ccStructureHome[$type]->find(fn(\structure\Structure $eStructure) => $cStructureFavorite->offsetExists($eStructure['id']) === FALSE, clone: FALSE);

			if($cStructure->notEmpty()) {
				$ccStructureLauncher[$type] = $cStructure;
			}

		}

		return $ccStructureLauncher;

	}

	/**
	 * Ce qu'une structure présentée en grand porte sur l'accueil : les raccourcis que le tableau de
	 * bord porte en tête, que ce tableau soit ouvert ou non (décidé le 2026-10-30), leur déclaration
	 * ne dépendant pas de `DashboardSetting`, et sans ceux qu'elle garde au tableau de bord, les
	 * outils de la Boîte (`home` à `FALSE`, décidé le 2026-11-11). Ceux de la grille de démarrage
	 * (`DashboardSetting::HOME_START`) y restent, et la carte les range (`HomeUi`). Seule l'entrée de la ferme suit le
	 * réglage : elle mène au tableau de bord quand il est ouvert, sinon où mène le menu de compte.
	 *
	 * Sa base s'ouvre comme sur toute page de la structure (`StructureLib::load()`), donc en jouant
	 * les migrations de structure qu'elle n'aurait pas encore passées.
	 */
	private static function loadStructure(\structure\Structure $eStructure): void {

		// Une AMAP ou un groupe en grand n'a que sa porte, celle de son icône : raccourcis, tableau de
		// bord et fonctionnalités sont ceux d'une ferme, dans sa base.
		if($eStructure->isProducer() === FALSE) {
			$eStructure['shortcuts'] = [];
			$eStructure['hasDashboard'] = FALSE;
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$eStructure['shortcuts'] = self::getShortcuts($eStructure);
		$eStructure['hasDashboard'] = \dashboard\DashboardSetting::isEnabled($eStructure);
		$eStructure['startUsed'] = $eStructure->getStartedFeaturesUsed();

	}

	/** Les raccourcis d'une structure dont la base est ouverte. */
	private static function getShortcuts(\structure\Structure $eStructure): array {

		return array_filter(
			\dashboard\DashboardLib::loadShortcuts($eStructure, \dashboard\PreferenceLib::getByMember($eStructure)),
			fn(array $shortcut): bool => $shortcut['declaration']['home'] !== FALSE
		);

	}

}
?>
