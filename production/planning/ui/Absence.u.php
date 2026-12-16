<?php
namespace planning;

/**
 * L'onglet Absences du planning, à toute personne au planning (`\hr\Absence::assertPlanning()`) : ses absences,
 * avec la demande d'une nouvelle, puis celles de l'équipe.
 */
class AbsenceUi {

	/**
	 * La semaine ne change rien à la liste : elle suit l'adresse pour que les autres onglets rouvrent celle d'où
	 * l'on vient.
	 */
	public static function url(\structure\Structure $eStructure, ?string $week = NULL): string {

		$url = \structure\StructureUi::urlStructure($eStructure).'/planning/absences';

		if($week !== NULL and $week !== \Clock::week()) {
			$url .= '/'.$week;
		}

		return $url;

	}

	public function getHeader(): string {
		return \main\DesignUi::getPageHeader(s("Absences"));
	}

	/**
	 * Les siennes d'abord, avec leur ajout, puis l'équipe (décidé le 19/10). L'ajout ne vise que la personne connectée,
	 * gérant compris (décidé le 20/10) : le gérant saisit une absence validée, les autres la demandent. Le choix de la
	 * personne reste à l'onglet Absences de l'équipe, et le bloc vide de l'équipe n'a donc pas de geste.
	 */
	public function get(\structure\Structure $eStructure, string $week, \structure\Member $eMember, bool $manage, bool $canCreate, \Collection $cAbsence, array $upcoming): string {

		$uiAbsence = new \hr\AbsenceUi();

		$h = new TabUi()->get($eStructure, $week, 'absences', $eMember);

		// Une liste vide porte son geste d'ajout dans le bloc qui le dit, et une liste remplie au bout de son titre, comme
		// sur la fiche d'une personne (`\structure\MemberUi::getUserRecord()`).
		$h .= \main\DesignUi::getTitle('h3', s("Mes absences"), ($canCreate and $cAbsence->notEmpty()) ? '<div>'.$this->getCreate($eStructure, $manage, 'btn btn-outline-primary').'</div>' : '');

		$h .= $uiAbsence->getRequester($cAbsence, $canCreate ? $this->getCreate($eStructure, $manage, 'btn btn-primary') : '');

		$h .= \main\DesignUi::getTitle('h3', s("Absences de l'équipe dans le mois à venir"), class: 'mt-2');

		$h .= $uiAbsence->getUpcoming($eStructure, $upcoming);

		return $h;

	}

	/**
	 * Le geste d'ajout de « Mes absences » : le gérant saisit son absence, les autres la demandent.
	 */
	protected function getCreate(\structure\Structure $eStructure, bool $manage, string $class): string {
		return '<a href="/hr/absence:create?structure='.$eStructure['id'].'&origin=planning" class="'.$class.'">'.\Asset::icon('plus-circle').' '.($manage ? s("Ajouter une absence") : s("Demander une absence")).'</a>';
	}

}
?>
