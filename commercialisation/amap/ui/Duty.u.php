<?php
namespace amap;

/**
 * Les postes de permanence du collectif, vus par le bureau : toutes les dates à venir dans une grille,
 * une ligne par date et une colonne par poste, que le téléphone range en une carte par date et un rang
 * par poste (`util-table-stack`). Chaque case dit qui tient le poste et ce qui lui manque, et mène à
 * l'inscription. Au-dessus, la ligne de chiffres compte les dates par état, et chaque chiffre filtre la
 * grille. Les réglages vivent sur leur page, `/ferme/{id}/configuration/permanences`
 * (`arbitrages/f1-reglages-page.md`), et non au bas de cet écran.
 *
 * La date se présente comme dans « Mes permanences » de l'adhérent (`VolunteerUi::getPeriodRow()`) : son
 * calendrier, puis son jour en gras.
 *
 * Trois nœuds portent un identifiant que les gestes visent (`view/duty.v.php`, `view/volunteer.v.php`) :
 * `#amap-duty-planning`, qu'un poste ajouté, corrigé ou retiré remplace, ses colonnes pouvant
 * changer ; `#amap-duty-date-{id}` et `#amap-duty-figures`, qu'une inscription ou une désinscription
 * remplacent, un inscrit ne changeant aucune colonne.
 *
 * Le filtre de la ligne de chiffres est une adresse (`?filter=`, `DutyLib::getFilter()`), comme le
 * chiffre « à encaisser » de la liste des adhérents (`CustomerUi::getFigures()`) : il se pose sur
 * `#amap-duty-planning` (`data-filter`, que `duty.css` lit), et chaque lien qui ouvre un panneau de la grille le porte, pour
 * que le geste le reposte et que la réponse revienne filtrée.
 */
class DutyUi {

	public static function urlList(\structure\Structure $eStructure, ?string $filter = NULL): string {
		return '/ferme/'.$eStructure['id'].'/permanences'.($filter === NULL ? '' : '?filter='.$filter);
	}

	public static function urlCreate(Distribution $eDistribution, ?string $filter, \shop\Point $ePoint = new \shop\Point()): string {
		return '/amap/duty:create?distribution='.$eDistribution['id'].($ePoint->empty() ? '' : '&point='.$ePoint['id']).self::getFilterParameter($filter);
	}

	public static function urlUpdate(Duty $eDuty, ?string $filter): string {
		return '/amap/duty:update?id='.$eDuty['id'].self::getFilterParameter($filter);
	}

	/**
	 * Le filtre posé, à la suite des paramètres d'un lien qui ouvre un panneau de la grille. Il s'écrit
	 * tel quel : `$filter` vient de `DutyLib::getFilter()` ou de `GET('filter', Duty::STAFFINGS)`, donc
	 * d'une valeur de l'énumération.
	 */
	public static function getFilterParameter(?string $filter): string {
		return ($filter === NULL) ? '' : '&filter='.$filter;
	}

	/**
	 * La campagne aux adhérents (`AMAP_MEMBER`), remplie du planning des prochaines dates par la page de
	 * création (`selling/page/campaign.p.php`, paramètre `planning`).
	 */
	public static function urlSendPlanning(\structure\Structure $eStructure): string {

		return \selling\CampaignUi::urlCreate(new \selling\Campaign([
			'structure' => $eStructure,
			'source' => \selling\Campaign::AMAP_MEMBER
		])).'&planning=1';

	}

	/** Le filtre posé, reposté par un geste qui part d'un panneau sans formulaire, sous la même garde. */
	public static function getFilterPost(?string $filter): string {
		return ($filter === NULL) ? '' : ' post-filter="'.$filter.'"';
	}

	/**
	 * Le titre de l'écran, posé en `mainTitle` par la vue comme sur les autres écrans du collectif. C'est
	 * le nom du menu Adhérents, dont Permanences est une page : la page ouverte se lit dans les onglets
	 * de tête. Ni jeton ni ligne de tête : la liste court sur toutes les dates à venir.
	 *
	 * « Envoyer le planning » n'y paraît que si la page le permet (`$planningSend`, `page/duty.p.php`) :
	 * une date à venir porte un poste, et le connecté écrit aux adhérents.
	 */
	public function getTitle(\structure\Structure $eStructure = new \structure\Structure(), bool $planningSend = FALSE, int $level = 1, bool $help = FALSE): string {

		return \main\DesignUi::getPageHeader(
			s("Adhérents"),
			tools: HelpUi::getButton('duties', $help),
			create: $planningSend ? \main\DesignUi::getActionButton(s("Envoyer le planning"), 'envelope', ['href' => self::urlSendPlanning($eStructure)]) : '',
			level: $level
		);

	}

	/**
	 * L'objet de la campagne du planning : la première et la dernière des dates envoyées
	 * (`DutyLib::getToSend()`), chacune avec son année quand elle n'est pas celle en cours.
	 */
	public static function getCampaignSubject(\Collection $cDistribution): string {

		$date = fn(Distribution $eDistribution) => \util\DateUi::textual($eDistribution['shopDate']['deliveryDate'], $eDistribution['withYear'] ? \util\DateUi::DATE : \util\DateUi::DAY_MONTH);

		if($cDistribution->count() === 1) {
			return s("Le planning des permanences du {value}", $date($cDistribution->first()));
		}

		return s("Le planning des permanences du {from} au {to}", [
			'from' => $date($cDistribution->first()),
			'to' => $date($cDistribution->last())
		]);

	}

	/**
	 * Le contenu de la campagne du planning, que l'éditeur reprend (`XmlLib::fromHtml()`) et que le
	 * bureau retouche avant l'envoi : un instantané des dates de `DutyLib::getToSend()`.
	 *
	 * Chaque date porte un titre, puis ses postes rangés par point quand elle en sert plusieurs, chacun
	 * avec ses inscrits nommés et ce qui lui manque : les places à pourvoir, ou le nombre d'inscrits
	 * face aux places sur un poste trop rempli. La fin dit comment prendre une place : « Mes
	 * permanences » en inscription libre, une réponse à l'e-mail quand le bureau inscrit seul, la
	 * campagne partant avec l'adresse de l'AMAP en réponse (`selling\CampaignLib::sendOne()`).
	 */
	public static function getCampaignContent(\structure\Structure $eStructure, Configuration $eConfiguration, \Collection $cDistribution): string {

		$h = '<p>'.s("Voici les permanences des prochaines distributions, et les places qui restent à pourvoir.").'</p>';

		foreach($cDistribution as $eDistribution) {

			$h .= '<h3>'.DistributionUi::getDistributionTitle($eDistribution).'</h3>';

			$severalPoints = ($eDistribution['cPointDuty']->count() > 1);

			foreach($eDistribution['cPointDuty'] as $ePoint) {

				if($ePoint['cDuty']->empty()) {
					continue;
				}

				if($severalPoints) {
					$h .= '<p><b>'.encode($ePoint['name']).'</b></p>';
				}

				$h .= '<ul>';

				foreach($ePoint['cDuty'] as $eDuty) {
					$h .= '<li><b>'.encode($eDuty['name']).'</b><br/>'.self::getCampaignStaffing($eDuty).'</li>';
				}

				$h .= '</ul>';

			}

		}

		$h .= '<p>'.s("Une place à pourvoir vous convient ?").' ';

		if($eConfiguration['dutyMode'] === Configuration::FREE) {
			$h .= '<a href="'.VolunteerUi::urlAbsolute($eStructure).'">'.s("S'inscrire à une permanence").'</a>';
		} else {
			$h .= s("Répondez à cet e-mail, il arrive à {value}.", encode($eStructure['name']));
		}

		$h .= '</p>';

		return $h;

	}

	/** Les inscrits d'un poste, nommés, puis ses places à pourvoir, ou ses inscrits face à ses places s'il en a trop. */
	private static function getCampaignStaffing(Duty $eDuty): string {

		$parts = array_values(array_map(fn(Volunteer $eVolunteer) => encode(VolunteerUi::getCustomerName($eVolunteer['customer'])), iterator_to_array($eDuty['cVolunteer'])));

		if($eDuty['free'] > 0) {
			$parts[] = p("{value} place à pourvoir", "{value} places à pourvoir", $eDuty['free']);
		} else if($eDuty['free'] < 0) {
			$parts[] = p("{filled} inscrits pour {value} place", "{filled} inscrits pour {value} places", $eDuty['places'], ['filled' => $eDuty['filled']]);
		}

		return implode(', ', $parts);

	}

	/**
	 * « Quelque part » : une liste déclarée par le collectif, ou un poste posé sur une date à venir. La
	 * seule liste ne suffit pas, une base qui a servi avant que `duties` n'existe portant des postes
	 * date par date, que l'écran vide cacherait derrière « Aucun poste ». La tête et le corps de l'écran
	 * lisent le même verdict.
	 */
	protected static function hasDuty(Configuration $eConfiguration, array $summary): bool {
		return ($eConfiguration['duties'] !== [] or $summary['upcomingDuties'] > 0);
	}

	/**
	 * Le corps de l'écran. Trois états : aucune distribution à tenir, des distributions mais aucun poste
	 * nulle part, et le planning. Le premier se dédouble selon que la saison peut se poser.
	 *
	 * Tout ce qui se compte vient de la page (`DutyLib::applyStaffing()`, `applyColumns()`,
	 * `getSummary()`, `getColumns()`) : l'UI ne fait qu'écrire ce qu'elle reçoit. `$hasDistribution` en
	 * fait partie, et ne se déduit pas de `$cDistribution`, qui ne porte que les dates à venir alors que
	 * le fait couvre toute l'histoire de l'AMAP.
	 */
	public function getScreen(\structure\Structure $eStructure, Configuration $eConfiguration, \Collection $cDistribution, array $columns, array $summary, ?string $filter, ?string $seasonMissing, bool $hasDistribution, bool $seasonCreate): string {

		if($summary['upcoming'] === 0) {

			// Un poste n'existe que sur une distribution : sans date à tenir, il n'y a rien à déclarer, et
			// l'écran mène là où les dates se posent plutôt que d'offrir un geste sans effet.
			//
			// Quand la saison elle-même ne peut pas se poser, c'est le fait qui manque qui est dit, avec les
			// mots de l'écran des distributions : ils nomment le fait et non l'écran, et un même fait ne se
			// raconte pas deux fois.
			if($seasonMissing !== NULL) {

				$wording = DistributionUi::getCollectionMissingWording($eStructure, $seasonMissing, $hasDistribution);

				return self::getEmpty($wording['title'], $wording['text'], $wording['button'], $wording['url']);

			}

			// Fermée, l'AMAP ne pose plus de dates (`Structure::acceptAmapDates()`), comme sur l'écran des distributions.
			if($seasonCreate === FALSE) {
				return '<div class="util-empty">'.s("L'AMAP est fermée et n'a plus de distribution à venir.").'</div>';
			}

			return self::getEmpty(
				s("Aucune distribution à venir"),
				s("Les permanences se tiennent sur les dates de l'AMAP. Posez les dates, les postes suivront."),
				s("Poser les dates"),
				DistributionUi::urlCreateCollection($eStructure)
			);

		}

		if(self::hasDuty($eConfiguration, $summary) === FALSE) {

			return self::getEmpty(
				s("Aucun poste de permanence"),
				p(
					"Déclarez les postes de l'AMAP et le nombre de personnes attendues : ils seront posés sur la distribution à venir, puis corrigés date par date.",
					"Déclarez les postes de l'AMAP et le nombre de personnes attendues : ils seront posés sur les {value} distributions à venir, puis corrigés date par date.",
					$summary['upcoming']
				),
				s("Déclarer les postes"),
				ConfigurationUi::urlDuty($eStructure)
			);

		}

		return self::getPlanning($eStructure, $cDistribution, $columns, $summary, $filter);

	}

	/** Le planning, filtre compris : l'écran le rend, et un geste sur un poste le remplace entier. */
	public static function getPlanning(\structure\Structure $eStructure, \Collection $cDistribution, array $columns, array $summary, ?string $filter): string {

		$h = '<div id="amap-duty-planning" class="mb-4"'.($filter === NULL ? '' : ' data-filter="'.$filter.'"').'>';
			$h .= self::getGrid($eStructure, $cDistribution, $columns, $summary, $filter);
		$h .= '</div>';

		return $h;

	}

	protected static function getEmpty(string $title, string $text, string $button, string $url): string {

		return \main\DesignUi::getBlockEmpty($title, $text, '<a href="'.$url.'" class="btn btn-primary">'.$button.'</a>', cta: TRUE);

	}

	/**
	 * Ce que `#amap-duty-planning` porte : la ligne de chiffres, puis la grille. Une colonne par poste
	 * (`DutyLib::getColumns()`), et une ligne par date à venir, annulées comprises.
	 */
	public static function getGrid(\structure\Structure $eStructure, \Collection $cDistribution, array $columns, array $summary, ?string $filter): string {

		\Asset::css('amap', 'duty.css');
		\Asset::js('amap', 'duty.js');

		$h = self::getFigures($eStructure, $summary, $filter);

		$h .= '<table id="amap-duty-dates" class="tr-even util-table-stack util-list-cards">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th></th>';
					foreach($columns as $name) {
						$h .= '<th>'.encode($name).'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				foreach($cDistribution as $eDistribution) {
					$h .= self::getDate($eDistribution, $columns, $filter);
				}
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les dates à tenir comptées par état (`DutyLib::getSummary()`), un chiffre nul n'étant pas écrit.
	 * Chaque chiffre est un lien vers la grille réduite aux dates de son état, et le chiffre choisi
	 * (`util-figure-selected`) mène à la grille entière, comme les chiffres d'état d'une liste de
	 * l'e-learning (`CourseUi::getStateFigures()`). Le serveur marque ce chiffre, comme celui de la liste
	 * des adhérents (`CustomerUi::getFigures()`). Le lien garde le défilement (`data-ajax-keep-scroll`) :
	 * la ligne de chiffres se touche au milieu de la page, et la grille reste là où l'œil la lisait.
	 */
	public static function getFigures(\structure\Structure $eStructure, array $summary, ?string $filter): string {

		$labels = [
			Duty::STAFFING_NONE => p("date sans inscrit", "dates sans inscrit", $summary['staffing'][Duty::STAFFING_NONE]),
			Duty::STAFFING_PARTIAL => p("date à compléter", "dates à compléter", $summary['staffing'][Duty::STAFFING_PARTIAL]),
			Duty::STAFFING_COMPLETE => p("date complète", "dates complètes", $summary['staffing'][Duty::STAFFING_COMPLETE])
		];

		$items = [];

		foreach($labels as $staffing => $label) {

			if($summary['staffing'][$staffing] === 0) {
				continue;
			}

			$selected = ($staffing === $filter);

			$items[] = \main\DesignUi::getFiguresLineItem((string)$summary['staffing'][$staffing], $label, self::urlList($eStructure, $selected ? NULL : $staffing), $selected ? 'selected' : '', attributes: ['data-ajax-keep-scroll']);

		}

		return \main\DesignUi::getFiguresLine($items, 'mb-2', id: 'amap-duty-figures');

	}

	/**
	 * Une date : sa case de tête, puis une case par colonne (`dutyColumns`, `DutyLib::applyColumns()`).
	 * La ligne porte son état (`data-staffing`), que le filtre lit ; une date sans poste n'en a pas, et
	 * le filtre la cache comme toute date d'un autre état.
	 *
	 * Une date annulée garde ses postes (`DutyLib::fillWithdrawn()`) mais ne se tient plus : sa case de
	 * tête seule, sur toute la ligne, le jour barré, sans roue ni case, comme sur l'écran d'un producteur
	 * (`DistributionUi::getHeldDeckCanceled()`).
	 *
	 * Une date de plusieurs points n'entre pas dans les colonnes (`DutyLib::isGrid()`) : ses postes
	 * tiennent sur une case qui couvre les colonnes, rangés sous chacun de ses points (`cPointDuty`,
	 * G11-11), chacun avec la case qu'il aurait dans sa colonne.
	 */
	public static function getDate(Distribution $eDistribution, array $columns, ?string $filter): string {

		$id = 'amap-duty-date-'.$eDistribution['id'];

		if($eDistribution['status'] === Distribution::CANCELED) {

			$title = '<span class="util-strikethrough">'.DistributionUi::getDistributionTitle($eDistribution).'</span> '.DistributionUi::getCanceledBadge();

			$h = '<tr id="'.$id.'" class="amap-duty-date">';
				$h .= '<td colspan="'.(count($columns) + 1).'" class="util-table-stack-block">'.self::getDateHead($eDistribution, $title, '').'</td>';
			$h .= '</tr>';

			return $h;

		}

		$h = '<tr id="'.$id.'" class="amap-duty-date"'.($eDistribution['staffing'] === NULL ? '' : ' data-staffing="'.$eDistribution['staffing'].'"').'>';
			$h .= self::getDateCells($eDistribution, $columns, $filter);
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Les cases d'une date tenue, sans sa ligne : un geste d'inscription les remplace dans la ligne restée
	 * en place et en change l'état (`data-staffing`), une ligne de tableau ne se remplaçant pas d'un
	 * bloc, le cadriciel la lisant hors de toute table (`renderOuter()`, `lime.js`). Les cases suivent
	 * les colonnes du moment : un poste ajouté par un autre depuis le chargement de la page les décale
	 * sous l'en-tête jusqu'au prochain rechargement.
	 */
	public static function getDateCells(Distribution $eDistribution, array $columns, ?string $filter): string {

		$h = '<td class="util-table-stack-block">'.self::getDateCell($eDistribution, $filter).'</td>';

		if($eDistribution['cPointDuty']->count() > 1) {

			$h .= '<td colspan="'.max(1, count($columns)).'" class="util-table-stack-block">';
				foreach($eDistribution['cPointDuty'] as $ePointDuty) {
					$h .= self::getPointCell($eDistribution, $ePointDuty, $filter);
				}
			$h .= '</td>';

		} else {

			foreach($eDistribution['dutyColumns'] as $column => $eDuty) {
				$h .= '<td class="util-table-stack-block" data-label="'.encode($columns[$column]).'">'.($eDuty->empty() ? '' : self::getDutyCell($eDuty, $eDistribution['assertVolunteer'], $filter)).'</td>';
			}

		}

		return $h;

	}

	/** La case de tête d'une date tenue : le jour, ce qu'en est la permanence, et la roue. */
	protected static function getDateCell(Distribution $eDistribution, ?string $filter): string {

		$title = '<b>'.DistributionUi::getDistributionTitle($eDistribution).'</b>';

		if($eDistribution['cDuty']->empty()) {
			$title .= '<div class="util-annotation">'.s("Aucun poste sur cette distribution").'</div>';
		} else {
			$title .= '<div>'.self::getDeckBadge($eDistribution).'</div>';
		}

		$gear = $eDistribution['assertDuty'] ? self::getDateGear($eDistribution, $filter) : '';

		return self::getDateHead($eDistribution, $title, $gear);

	}

	/** Le calendrier, le titre de la date, puis la roue quand il y en a une. */
	protected static function getDateHead(Distribution $eDistribution, string $title, string $gear): string {

		$h = '<div class="flex-justify-space-between flex-align-center">';
			$h .= '<div class="flex-align-center">';
				$h .= \util\DateUi::calendar($eDistribution['shopDate']['deliveryDate']);
				$h .= '<div>'.$title.'</div>';
			$h .= '</div>';
			$h .= $gear;
		$h .= '</div>';

		return $h;

	}

	/**
	 * La roue d'une date : ajouter un poste sur cette seule date (R-52), puis ouvrir le panneau de chacun
	 * de ses postes, où se corrigent son nom et ses places, et où l'on désinscrit.
	 *
	 * Une date de plusieurs points demande où ajouter, une entrée par point, et le poste se range sous ce
	 * point ; une date d'un seul point n'a rien à demander.
	 */
	protected static function getDateGear(Distribution $eDistribution, ?string $filter): string {

		$items = '';

		if($eDistribution['cPointDuty']->count() > 1) {

			foreach($eDistribution['cPointDuty'] as $ePointDuty) {
				$items .= '<a href="'.self::urlCreate($eDistribution, $filter, $ePointDuty).'" class="dropdown-item">'.s("Ajouter un poste à {value}", encode($ePointDuty['name'])).'</a>';
			}

		} else {
			$items .= '<a href="'.self::urlCreate($eDistribution, $filter).'" class="dropdown-item">'.s("Ajouter un poste").'</a>';
		}

		foreach($eDistribution['cDuty'] as $eDuty) {
			$items .= '<a href="'.self::urlUpdate($eDuty, $filter).'" class="dropdown-item">'.s("Modifier {value}", encode($eDuty['name'])).'</a>';
		}

		return \main\DesignUi::getGear($items, DistributionUi::getDistributionTitle($eDistribution), 'btn-sm');

	}

	/** Les postes d'une date de plusieurs points tenus à l'un d'eux : le point, puis un poste par ligne. */
	protected static function getPointCell(Distribution $eDistribution, \shop\Point $ePointDuty, ?string $filter): string {

		$h = '<div class="color-muted">'.self::getPointSlot($eDistribution, $ePointDuty, bold: FALSE).'</div>';

		foreach($ePointDuty['cDuty'] as $eDuty) {
			$h .= '<div class="mb-1"><b>'.encode($eDuty['name']).'</b> '.self::getDutyCell($eDuty, $eDistribution['assertVolunteer'], $filter).'</div>';
		}

		return $h;

	}

	/**
	 * Une case de poste : qui le tient, puis ce qui lui manque et le geste qui le comble. Au bureau, le
	 * geste prend sa ligne sous la place (`br.hide-sm-down`), la colonne étant trop étroite pour les
	 * deux ; au téléphone, ils se suivent sur la ligne du poste. L'icône suit le libellé : devant lui, elle
	 * restait seule au bout de la ligne quand le libellé passait à la suivante.
	 *
	 * Un poste en surnombre (`free < 0`) se lit comme un poste tenu. Sans le droit d'inscrire
	 * (`assertVolunteer`, `DutyLib::applyAssertions()`), la case dit le manque sans mener nulle part.
	 */
	protected static function getDutyCell(Duty $eDuty, bool $assertVolunteer, ?string $filter): string {

		$names = [];

		foreach($eDuty['cVolunteer'] as $eVolunteer) {
			$names[] = VolunteerUi::getName($eVolunteer);
		}

		$h = implode(', ', $names);

		if($eDuty['free'] > 0) {

			if($names !== []) {
				$h .= '<br/>';
			}

			$h .= p("{value}&nbsp;place à pourvoir", "{value}&nbsp;places à pourvoir", $eDuty['free']);

			if($assertVolunteer) {
				$h .= ' <br class="hide-sm-down"/><a href="'.VolunteerUi::urlCreate($eDuty, 'duty', $filter).'" class="util-unit">'.s("Inscrire quelqu'un").'&nbsp;'.\Asset::icon('person-plus-fill').'</a>';
			}

		}

		return $h;

	}

	/**
	 * Le nom d'un point en gras, son adresse quand on la demande, puis ses heures à cette date,
	 * insécables (`duty.css`). Le planning, « Mes permanences », l'accueil et le panneau d'ajout d'un
	 * poste nomment le point de la même façon ; la carte de l'inscrit y ajoute l'adresse, parce qu'elle
	 * dit où se présenter.
	 *
	 * Sur l'écran des permanences (`bold: FALSE`), le point ne fait que ranger les postes : son gras
	 * disputerait le premier plan au poste qui manque de monde, seul à devoir ressortir. Le nom s'y
	 * détache par contraste, et les heures s'atténuent derrière lui.
	 */
	public static function getPointSlot(Distribution $eDistribution, \shop\Point $ePoint, bool $withAddress = FALSE, bool $bold = TRUE): string {

		$slot = DistributionUi::getPointSlotValue($eDistribution, $ePoint);

		$h = $bold ? '<b>'.encode($ePoint['name']).'</b>' : encode($ePoint['name']);

		if($withAddress) {

			$address = DistributionUi::getPointAddress($ePoint);

			if($address !== NULL) {
				$h .= ', '.$address;
			}

		}

		// Le séparateur entre dans la plage insécable (`.amap-duty-slot`) : quand les heures passent à la
		// ligne, il part avec elles au lieu de finir seul la ligne du point.
		if($slot !== NULL) {
			$h .= ' <span class="amap-duty-slot'.($bold ? '' : ' color-muted').'">· '.$slot.'</span>';
		}

		return $h;

	}

	/**
	 * L'état de remplissage d'une date, sous son jour, et sur la fiche de la prochaine
	 * distribution (`DistributionUi::getRecordNext()`), qui le dit dans les mêmes mots.
	 *
	 * Une date sans poste n'en porte pas : sa case dit déjà « Aucun poste sur cette distribution », et
	 * une pastille le répéterait dans la même case.
	 *
	 * Aucun des états n'est une alerte : une date non pourvue à trois mois est la situation normale d'une
	 * saison qu'on vient de poser. Le vert dit ce qui est fait, l'ardoise ce qui reste à faire, qu'il
	 * manque tout le monde ou une partie.
	 */
	public static function getDeckBadge(Distribution $eDistribution): string {

		if($eDistribution['staffing'] === NULL) {
			return '';
		}

		return ' '.self::getFilledBadge($eDistribution['staffing'], $eDistribution['places'], $eDistribution['filled']);

	}

	/**
	 * La pastille seule, pour qui ne tient que les comptes de la date : le bloc des permanences de
	 * l'accueil (`DashboardUi`) reçoit des scalaires et non la distribution. L'état vient de
	 * `DutyLib::applyStaffing()`, seule à en écrire la règle, que le filtre de la grille lit aussi.
	 */
	public static function getFilledBadge(string $staffing, int $places, int $filled): string {

		return match($staffing) {
			Duty::STAFFING_COMPLETE => '<span class="badge badge-success badge-dot">'.s("complète").'</span>',
			Duty::STAFFING_NONE => '<span class="badge badge-draft badge-dot">'.s("aucun inscrit sur {value}", $places).'</span>',
			Duty::STAFFING_PARTIAL => '<span class="badge badge-draft badge-dot">'.p("{value} inscrit sur {total}", "{value} inscrits sur {total}", $filled, ['total' => $places]).'</span>'
		};

	}

	/** Qui tient le poste, et ce qui manque. */
	public static function getDeckRowVolunteers(Duty $eDuty): string {

		$names = [];

		foreach($eDuty['cVolunteer'] as $eVolunteer) {
			$names[] = VolunteerUi::getName($eVolunteer);
		}

		// « Personne » est toute la ligne, les places libres ne sont qu'une précision derrière les noms :
		// la seconde s'atténue, la première ne le peut pas sans disparaître.
		if($eDuty['free'] > 0) {
			$names[] = ($names === [])
				? s("Personne")
				: '<span class="color-muted">'.p("{value} place libre", "{value} places libres", $eDuty['free']).'</span>';
		}

		return implode(' · ', $names);

	}

	public function create(Duty $eDuty, ?string $filter): \Panel {

		$eDuty->expects(['distribution' => ['shopDate' => ['deliveryDate']]]);

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/duty:doCreate');

			$h .= $form->hidden('distribution', $eDuty['distribution']);
			$h .= $form->hidden('filter', $filter);

			// Le point vient du bouton qui a ouvert le panneau, sous la bande du point, et ne se change pas
			// ici : le poste se pose sous la bande où l'on a cliqué.
			if($eDuty['point']->notEmpty()) {
				$h .= $form->hidden('point', $eDuty['point']);
			}

			$h .= $form->dynamicGroups($eDuty, ['name', 'places']);

			$h .= $form->group(content: $form->submit(s("Ajouter le poste")));

		$h .= $form->close();

		$subTitle = DistributionUi::getDistributionTitle($eDuty['distribution']);

		if($eDuty['point']->notEmpty()) {
			$subTitle .= '<div>'.self::getPointSlot($eDuty['distribution'], $eDuty['point']).'</div>';
		}

		return new \Panel(
			id: 'panel-amap-duty-create',
			title: s("Ajouter un poste"),
			subTitle: $subTitle,
			body: $h
		);

	}

	/**
	 * Le panneau d'un poste : ses réglages sur cette seule date, et les gens qui le tiennent.
	 *
	 * Les inscrits sont **sous** le formulaire et non dedans : ce sont deux gestes, l'un enregistre le
	 * poste, l'autre inscrit ou désinscrit quelqu'un, et chacun part pour son compte. C'est la seule
	 * place du produit où l'on désinscrit, la case du poste dans la grille ne pouvant pas porter un
	 * geste par inscrit sans devenir illisible.
	 *
	 * « Retirer le poste » disparaît dès que quelqu'un le tient (`Duty::acceptDelete()`), et son
	 * absence s'explique d'elle-même : la liste juste en dessous dit qui il faudrait désinscrire.
	 */
	public function update(Duty $eDuty, ?string $filter): \Panel {

		$eDuty->expects(['distribution' => ['shopDate' => ['deliveryDate']], 'cVolunteer', 'assertDelete']);

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/duty:doUpdate');

			$h .= $form->hidden('id', $eDuty);
			$h .= $form->hidden('filter', $filter);

			$h .= $form->dynamicGroups($eDuty, ['name', 'places']);

			$buttons = \main\DesignUi::getActionBar(
				$form->submit(s("Enregistrer")),
				$eDuty['assertDelete'] ? '<a data-ajax="/amap/duty:doDelete" post-id="'.$eDuty['id'].'"'.self::getFilterPost($filter).' data-confirm="'.s("Retirer ce poste de cette distribution ?").'" class="btn btn-outline-primary">'.s("Retirer le poste").'</a>' : ''
			);

			$h .= $form->group(content: $buttons);

		$h .= $form->close();

		$h .= self::getPanelVolunteers($eDuty, $filter);

		return new \Panel(
			id: 'panel-amap-duty-update',
			title: encode($eDuty['name']),
			subTitle: DistributionUi::getDistributionTitle($eDuty['distribution']),
			body: $h
		);

	}

	protected static function getPanelVolunteers(Duty $eDuty, ?string $filter): string {

		$free = $eDuty['places'] - $eDuty['cVolunteer']->count();

		$h = \main\DesignUi::getTitle(
			'h3',
			s("Les inscrits").($eDuty['cVolunteer']->empty() ? '' : ' '.\main\DesignUi::getCounter($eDuty['cVolunteer']->count())),
			$free > 0 ? '<a href="'.VolunteerUi::urlCreate($eDuty, 'duty', $filter).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Inscrire quelqu'un").'</a>' : '',
			'mt-2'
		);

		if($eDuty['cVolunteer']->empty()) {
			return $h.'<p class="color-muted">'.p("Personne n'est encore inscrit, {value} place est à pourvoir.", "Personne n'est encore inscrit, {value} places sont à pourvoir.", $free).'</p>';
		}

		$h .= '<div class="util-deck mb-2">';

			foreach($eDuty['cVolunteer'] as $eVolunteer) {

				$h .= '<div class="util-deck-row">';
					$h .= '<span class="util-deck-row-name">'.VolunteerUi::getName($eVolunteer).'</span>';
					if($eVolunteer->assertDelete()) {
						$h .= '<a data-ajax="/amap/volunteer:doDelete" post-id="'.$eVolunteer['id'].'" post-origin="duty"'.self::getFilterPost($filter).' data-confirm="'.s("Désinscrire cette personne de ce poste ?").'" class="btn btn-outline-primary btn-sm" data-waiter>'.s("Désinscrire").'</a>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		if($free > 0) {
			$h .= '<p class="color-muted">'.p("{value} place reste à pourvoir.", "{value} places restent à pourvoir.", $free).'</p>';
		}

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		// Aucun `append` sur `places` : « personnes » derrière un champ à 1 rendait « 1 personnes », et
		// l'intitulé du groupe dit déjà de quoi il s'agit.
		$d = Duty::model()->describer($property, [
			'name' => s("Poste"),
			'places' => s("Personnes attendues"),
		]);

		return $d;

	}

}
?>
