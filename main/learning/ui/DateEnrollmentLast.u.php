<?php
namespace learning;

/**
 * Les dernières inscriptions reçues sur les dates à venir d'un réseau et les dernières annulations,
 * chacune avec les places prises de sa date à cet instant, mêlées aux inscriptions à ses formations
 * en ligne (`NetworkHomeLib::getLastEnrollments()`) : quelques lignes sur le tableau de bord, et un
 * onglet de ses formations, à côté des prochaines dates. Le nom de la formation mène là où se fait la
 * confirmation, la liste des inscrits de la date ou le suivi de la formation en ligne. Sous 768 px,
 * chaque ligne se lit en rang qui mène entier à cette page (`util-table-stack-line`) : la personne,
 * la formation et sa date, puis le moment et les places.
 */
class DateEnrollmentLastUi {

	public function __construct() {
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');
	}

	public static function url(\structure\Structure $eStructure): string {
		return '/groupe/'.$eStructure['id'].'/formations/inscriptions';
	}

	/**
	 * La tuile du tableau de bord, sur toute la largeur : la liste garde ses quatre colonnes.
	 * `$withLink` mène à l'onglet des inscriptions, réservé à l'équipe : l'encadrant n'a pas le lien.
	 */
	public function getDashboard(\structure\Structure $eStructure, \Collection $cEnrollmentLast, bool $withLink = TRUE): string {

		if($cEnrollmentLast->empty()) {
			return '';
		}

		$h = $this->getList($cEnrollmentLast);

		if($withLink) {
			$h .= \structure\StructureCommunityUi::getDashboardMore(self::url($eStructure), s("Toutes les inscriptions"));
		}

		return \structure\StructureCommunityUi::getDashboardTile('learning', s("Dernières inscriptions aux formations"), $h, wide: TRUE);

	}

	/**
	 * L'onglet des formations, que l'onglet nomme déjà.
	 */
	public function getTab(\Collection $cEnrollmentLast): string {

		if($cEnrollmentLast->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucune inscription"));
		}

		return '<div class="mb-2">'.$this->getList($cEnrollmentLast).'</div>';

	}

	protected function getList(\Collection $cEnrollmentLast): string {

		$h = '<div class="util-table util-table-hover learning-table-last util-table-stack util-table-stack-line util-list-cards">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Stagiaire").'</div>';
				$h .= '<div>'.s("Formation").'</div>';
				$h .= '<div>'.s("Date").'</div>';
				$h .= '<div>'.s("Places").'</div>';
			$h .= '</div>';

			foreach($cEnrollmentLast as $eEnrollmentLast) {

				if($eEnrollmentLast instanceof Enrollment) {
					$h .= $this->getOnlineRow($eEnrollmentLast);
					continue;
				}

				$eDateEnrollment = $eEnrollmentLast;
				$eDate = $eDateEnrollment['date'];

				$course = '<a href="'.DateEnrollmentUi::urlList($eDate).'">'.encode($eDate['course']['name']).'</a>';

				$h .= '<div class="util-table-row util-table-row-open">';
					$h .= '<div>';
						$h .= '<b>'.$eDateEnrollment->getName().'</b>';
						$h .= '<div class="util-annotation util-text-ellipsis">'.DateEnrollmentUi::getStructure($eDateEnrollment).'</div>';
					$h .= '</div>';
					$h .= '<div class="util-table-stack-line-block">';
						$h .= $course;
						$h .= DateUpcomingUi::getDay($eDate);
					$h .= '</div>';
					$h .= '<div class="util-table-stack-line-value">'.$this->getWhen($eDateEnrollment).'</div>';
					// Le chevron est le geste propre au téléphone, sans jumeau : au bureau, le nom de la formation mène à
					// la même liste, et le CSS ne tire pas d'un lien de cellule celui qui couvre le rang
					// (`util-table-row-open`). Il précède la dernière cellule, où `util-table` pose son retrait.
					$h .= '<div class="hide-md-up util-table-stack-action"><a href="'.DateEnrollmentUi::urlList($eDate).'">'.\Asset::icon('chevron-right').'</a></div>';
					$h .= $this->getSeats($eDate);
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le rang d'une inscription à une formation en ligne, aux cellules d'un rang de date : « En ligne » à
	 * la place du jour, et une cellule vide à la place de la barre, une formation en ligne n'ayant pas
	 * de places. La formation mène à son suivi, où se confirme une demande.
	 */
	protected function getOnlineRow(Enrollment $eEnrollment): string {

		$url = ProgressUi::urlTrack($eEnrollment['course']);

		$h = '<div class="util-table-row util-table-row-open">';
			$h .= '<div>';
				$h .= '<b>'.$eEnrollment['user']->getName().'</b>';
				$h .= '<div class="util-annotation util-text-ellipsis">'.EnrollmentUi::getStructure($eEnrollment).'</div>';
			$h .= '</div>';
			$h .= '<div class="util-table-stack-line-block">';
				$h .= '<a href="'.$url.'">'.encode($eEnrollment['course']['name']).'</a>';
				$h .= '<div class="learning-dates-day"><span class="util-annotation">'.s("En ligne").'</span></div>';
			$h .= '</div>';
			$h .= '<div class="util-table-stack-line-value">'.$this->getOnlineWhen($eEnrollment).'</div>';
			// Le chevron du téléphone, sans jumeau, comme celui d'un rang de date.
			$h .= '<div class="hide-md-up util-table-stack-action"><a href="'.$url.'">'.\Asset::icon('chevron-right').'</a></div>';
			$h .= '<div></div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La réception d'une inscription en ligne, suivie de « À confirmer » pour une demande, et dessous la
	 * prise en charge qu'elle demande, comme l'annulation se dit sous son moment.
	 */
	protected function getOnlineWhen(Enrollment $eEnrollment): string {

		$h = s("{day} à {time}", [
			'day' => \util\DateUi::numeric($eEnrollment['createdAt'], \util\DateUi::DAY_MONTH),
			'time' => \util\DateUi::numeric($eEnrollment['createdAt'], \util\DateUi::TIME_HOUR_MINUTE)
		]);

		if($eEnrollment['status'] === Enrollment::REQUESTED) {

			$h .= ' <span class="badge badge-info">'.s("À confirmer").'</span>';

			if($eEnrollment['fundingRequested'] === TRUE) {
				$h .= '<div class="util-annotation util-annotation-inline-sm-down">'.s("Prise en charge demandée").'</div>';
			}

		}

		return $h;

	}

	/**
	 * Le dernier événement de la ligne, celui qui la range : « 06/11 à 15:32 » pour une inscription,
	 * suivi de « À confirmer » pour une demande, ou le moment de l'annulation, et dessous qui l'a faite.
	 * L'annulation n'a pas de pastille, plus haute qu'une ligne de texte, qui poussait le moment contre
	 * la barre des places (décidé le 2026-12-05). La liste se lit en jours proches, l'heure départage
	 * ceux d'un même jour.
	 */
	protected function getWhen(DateEnrollment $eDateEnrollment): string {

		if($eDateEnrollment['status'] === DateEnrollment::CANCELED) {

			$h = s("{day} à {time}", [
				'day' => \util\DateUi::numeric($eDateEnrollment['canceledAt'], \util\DateUi::DAY_MONTH),
				'time' => \util\DateUi::numeric($eDateEnrollment['canceledAt'], \util\DateUi::TIME_HOUR_MINUTE)
			]);
			$h .= '<div class="util-annotation util-annotation-inline-sm-down">'.match($eDateEnrollment['canceledBy']) {
				DateEnrollment::USER => s("Annulée par le stagiaire"),
				DateEnrollment::COMMUNITY => s("Annulée par l'équipe du réseau")
			}.'</div>';

			return $h;

		}

		$h = s("{day} à {time}", [
			'day' => \util\DateUi::numeric($eDateEnrollment['requestedAt'], \util\DateUi::DAY_MONTH),
			'time' => \util\DateUi::numeric($eDateEnrollment['requestedAt'], \util\DateUi::TIME_HOUR_MINUTE)
		]);

		if($eDateEnrollment['status'] === DateEnrollment::REQUESTED) {
			$h .= ' <span class="badge badge-info">'.s("À confirmer").'</span>';
		}

		return $h;

	}

	/**
	 * La cellule des inscrits d'une date, en barre sur ses places quand elle en a, celle de la tuile
	 * des dates (`DateUpcomingUi::getFill()`), dont les bulles disent les nombres, que la ligne ne
	 * répète pas (décidé le 2026-12-05). La marque se lit sur la ligne du jour
	 * (`DateUpcomingUi::getDay()`), et une date sans plafond n'a pas de barre.
	 */
	protected function getSeats(Date $eDate): string {

		if($eDate['seats'] === NULL) {
			return '<div></div>';
		}

		return '<div class="util-table-stack-line-value learning-table-last-seats"><div class="learning-table-last-gauge">'.DateUpcomingUi::getFill($eDate).'</div></div>';

	}

}
?>
