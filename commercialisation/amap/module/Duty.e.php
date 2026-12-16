<?php
namespace amap;

class Duty extends DutyElement {

	/**
	 * Le plafond de la **liste du collectif**, et de rien d'autre. Le formulaire n'en propose jamais
	 * autant, mais un POST se contourne et cette liste s'écrit sur **chaque** date : mille lignes
	 * coûteraient mille insertions par date, au report (`DutyLib::synchronizeUpcoming()`, dans une seule
	 * transaction ouverte) comme à la pose d'une saison (`DutyLib::copyFromTemplate()`, appelé date par
	 * date). `prepareTemplate()` refuse la liste au-delà, et le bouton d'ajout du panneau s'efface au
	 * même nombre (`data-limit`).
	 *
	 * ⚠️ Il ne plafonne pas le nombre de postes d'une distribution : l'ajout date par date
	 * (`DutyPage->create()`) ne compte rien. Le borner demanderait un `acceptCreate()` qui compte, et
	 * l'écran pose `assertCreate()` une fois par date (`DutyLib::applyAssertions()`) : une requête de plus
	 * par date, pour fermer un chemin où le bureau ajoute un poste à la fois sur sa propre AMAP.
	 */
	const LIMIT = 10;

	/**
	 * Où en est la permanence d'une date qui porte des postes (`DutyLib::applyStaffing()`), dans les
	 * mots de sa pastille (`DutyUi::getFilledBadge()`) : personne d'inscrit, une partie, ou tous les
	 * postes tenus. La ligne de chiffres de l'écran du bureau compte les dates par état et filtre sur lui.
	 */
	const STAFFING_NONE = 'none';
	const STAFFING_PARTIAL = 'partial';
	const STAFFING_COMPLETE = 'complete';

	const STAFFINGS = [self::STAFFING_NONE, self::STAFFING_PARTIAL, self::STAFFING_COMPLETE];

	/**
	 * La distribution voyage entière : `canRead()` lit son AMAP, `acceptWrite()` son état et le jour de
	 * sa date de boutique, et l'écran son jour. Aucun appelant ne peut deviner cette liste.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'distribution' => Distribution::getSelection()
		];

	}

	/**
	 * Le droit de la distribution qui le porte : un poste ne se lit pas plus étroitement que la date sur
	 * laquelle il se tient, donc tout le collectif, référent compris (R-62).
	 *
	 * ⚠️ Aucun écran ne l'exerce encore : `/ferme/{id}/permanences` est réservé au bureau, comme
	 * `/ferme/{id}/distributions` l'est déjà en production. H-2, le planning consultable par tout le
	 * collectif, se rendra pour les deux écrans ensemble, hors de ce lot (tranché par le chef de projet
	 * le 2026-09-21, sur la recette du maquetteur).
	 */
	public function canRead(): bool {

		$this->expects(['distribution' => ['amap']]);
		return $this['distribution']['amap']->canAmapCollective();

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retombe sur `canRead()`, qui s'ouvre au référent. Déclarer
	 * les postes engage tout le collectif, c'est le geste du bureau.
	 */
	public function canWrite(): bool {

		$this->expects(['distribution' => ['amap']]);
		return $this['distribution']['amap']->canManage();

	}

	/**
	 * L'état, et rien que lui, mais il se lit sur la distribution : une date passée ou annulée n'a plus
	 * de permanence à tenir, et une AMAP qui a éteint les permanences n'en règle plus aucune — sans
	 * effacer celles qu'elle a déjà posées, que rallumer la fonctionnalité retrouve.
	 *
	 * Pas d'`acceptCreate()` qui coupe l'héritage, contrairement à `Distribution` : un poste neuf porte
	 * sa distribution dès `getCreateElement()`, déjà chargée avec sa date de boutique, donc les trois
	 * questions valent aussi à la création.
	 *
	 * ⚠️ `ModuleApi` n'appelle que les `accept*` : une règle d'état rangée dans un `can*` lui serait
	 * invisible.
	 */
	public function acceptWrite(): bool {

		$this->expects(['distribution' => ['amap', 'status', 'shopDate' => ['deliveryDate']]]);

		return (
			$this['distribution']['amap']->conf(Configuration::class)->hasFeature('duties') and
			$this['distribution']['status'] === Distribution::ACTIVE and
			$this['distribution']['shopDate']->isPast() === FALSE
		);

	}

	/**
	 * Un poste que quelqu'un tient ne se retire pas : le retirer désinscrirait des gens sans le leur
	 * dire. Le bureau désinscrit d'abord, et le poste redevient retirable.
	 *
	 * ⚠️ Le compte se relit ici et ne se lit pas sur l'élément : celui de `doDelete` vient du
	 * `getById()` par défaut de `ModulePage`, avec `Duty::getSelection()`, qui ne porte aucune des
	 * propriétés que l'écran pose. Le seul écran qui pose la question, le panneau du poste, appelle
	 * donc cette méthode sur son propre élément (`page/duty.p.php`) : la règle n'a pas de second
	 * exemplaire, et tout terme ajouté ici vaut partout sans avoir à être reporté ailleurs.
	 *
	 * ⚠️ `ModulePage` pose la question hors transaction, donc la réponse a le temps de vieillir :
	 * `DutyLib::delete()` la repose derrière le verrou de la ligne, et c'est là seulement qu'elle
	 * engage. Celle-ci décide de l'écran.
	 */
	public function acceptDelete(): bool {

		return (
			$this->acceptWrite() and
			VolunteerLib::countByDuty($this) === 0
		);

	}

	/**
	 * Le point de retrait où le poste se tient, parmi ceux de sa date (G11-11) : le sien quand la date
	 * le sert, sinon le premier de la date. C'est la règle qui range un poste posé avant que les
	 * postes ne portent de point, sans reprise, et un poste dont le point a quitté la date : un poste
	 * se tient toujours à un point où l'AMAP distribue ce jour-là.
	 *
	 * Rend un point vide pour une date qui n'en sert aucun.
	 */
	public function getPointAmong(\Collection $cPoint): \shop\Point {

		$this->expects(['point']);

		return self::getPointAmongById($this['point']->empty() ? NULL : $this['point']['id'], $cPoint);

	}

	/** La même règle, pour une ligne de la liste du collectif, qui ne porte que l'id de son point. */
	public static function getPointAmongById(?int $point, \Collection $cPoint): \shop\Point {

		if($point !== NULL and $cPoint->offsetExists($point)) {
			return $cPoint[$point];
		}

		return $cPoint->first() ?? new \shop\Point();

	}

	public static function properties(\PropertyList $l): void {

		// Un point posté doit être l'un de ceux où le poste peut se tenir (`cPoint`, posé par le Lib) :
		// ceux de l'AMAP pour la liste du collectif, ceux de la date pour un poste ajouté à une date.
		// Un POST se forge, et rien d'autre ne relie l'identifiant à cette AMAP. Vide reste licite, le
		// poste se rangeant alors au premier point (`getPointAmong()`).
		$l->property('point')
			->addAfterCheck('available', function(\shop\Point $ePoint): bool {

				if($ePoint->empty()) {
					return TRUE;
				}

				$this->expects(['cPoint']);

				return $this['cPoint']->offsetExists($ePoint['id']);

			});

	}

}
?>
