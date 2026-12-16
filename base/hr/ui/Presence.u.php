<?php
namespace hr;

class PresenceUi {

	/**
	 * Les périodes d'une personne sur sa fiche, en tableau au bureau, une ligne par période et ses colonnes, comme ses
	 * absences dessous (`AbsenceUi::getLines()`), et en cartes au téléphone (util-table-stack, util-list-cards). Le
	 * bouton Modifier du bureau ouvre la modification, où se trouve la suppression ; au téléphone, le crayon prend sa
	 * place et la carte entière l'ouvre (`AbsenceUi::getOpen()`).
	 */
	public function getLines(\Collection $cPresence, bool $hr, string $create): string {

		if($cPresence->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucune période"), buttons: $create);
		}

		\Asset::css('hr', 'presence.css');

		$h = '<table class="tbody-even hr-presence-table util-table-stack util-list-cards">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Période").'</th>';
					if($hr) {
						$h .= '<th>'.s("Contrat").'</th>';
					}
					// Une seule tête pour le crayon et le bouton : chaque largeur ne montre que l'une des deux cellules.
					$h .= '<th class="td-min-content"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			// Les lignes se lisent comme un groupe de l'onglet Absences, d'un seul fond (`tbody-even`) et séparées par
			// un filet pointillé (`tbody-group-sub`).
			$h .= '<tbody class="tbody-group-sub">';

				foreach($cPresence as $ePresence) {

					$h .= '<tr class="hr-presence-row">';

						$h .= '<td class="td-vertical-align-middle hr-presence-period util-list-subject">'.$this->getPeriod($ePresence).'</td>';

						if($hr) {
							$h .= '<td class="td-vertical-align-middle hr-presence-contract">'.($ePresence['eContract']->notEmpty() ? ContractUi::getText($ePresence['eContract']) : '').'</td>';
						}

						$url = '/hr/presence:update?structure='.$ePresence['structure']['id'].'&id='.$ePresence['id'];

						// Le crayon, sans jumeau : au téléphone le lien couvre la carte entière, ce que le bouton du bureau ne peut
						// pas faire. Il précède ce bouton : la dernière cellule de la ligne prend la marge de fin du tableau,
						// qu'une cellule masquée au bureau garderait pour elle.
						$h .= '<td class="td-min-content td-vertical-align-middle hide-md-up hr-presence-open util-table-stack-action">';
							$h .= '<a href="'.$url.'" class="util-link-cover">'.\Asset::icon('pencil').'</a>';
						$h .= '</td>';

						$h .= '<td class="td-min-content text-end td-vertical-align-middle hide-sm-down">';
							$h .= '<a href="'.$url.'" class="btn btn-sm btn-outline-primary">'.s("Modifier").'</a>';
						$h .= '</td>';

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le geste d'ajout des périodes, sur la fiche d'une personne : au bout du titre de la section, ou dans le bloc qui
	 * dit qu'elle est vide (`MemberUi::getUserRecord()`).
	 */
	public static function getCreate(\structure\Member $eMember, string $class): string {

		$eStructure = $eMember['structure'];

		// Une période ne s'ajoute qu'à quelqu'un de l'équipe : les autres y entrent par leur première période.
		if($eMember['isTeammate']) {
			return '<a href="/hr/presence:create?structure='.$eStructure['id'].'&user='.$eMember['user']['id'].'" class="'.$class.'">'.\Asset::icon('plus-circle').' '.s("Nouvelle période").'</a>';
		} else {
			return '<a href="/hr/teammate:create?structure='.$eStructure['id'].'&user='.$eMember['user']['id'].'" class="'.$class.'">'.\Asset::icon('person-plus-fill').' '.s("Ajouter au planning").'</a>';
		}

	}

	public function getPeriod(Presence $ePresence): string {

		if($ePresence->empty()) {
			return s("Aucune période de présence");
		}

		if($ePresence['to'] === NULL) {
			if($ePresence->isComing()) {
				return s("à partir du {value}", \util\DateUi::numeric($ePresence['from']));
			} else {
				return s("depuis le {value}", \util\DateUi::numeric($ePresence['from']));
			}
		}

		return s("du {from} au {to}", ['from' => \util\DateUi::numeric($ePresence['from']), 'to' => \util\DateUi::numeric($ePresence['to'])]);

	}

	public function create(\structure\Structure $eStructure, Presence $ePresence, Contract $eContract): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/hr/presence:doCreate', ['class' => 'form-columns form-columns-33 form-columns-xs']);

			$h .= $form->hidden('structure', $eStructure['id']);

			$h .= $form->dynamicGroups($ePresence, ['user', 'from', 'to']);
			$h .= ContractUi::getFields($form, $eContract);

			$h .= $form->group(
				content: $form->submit(s("Ajouter la période de présence"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-presence-create',
			title: s("Ajouter une période de présence"),
			body: $h,
			close: 'reload'
		);

	}

	public function update(Presence $ePresence, Contract $eContract, bool $isLast): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$attributes = ['class' => 'form-columns form-columns-33 form-columns-xs'];

		// Un jour de départ avancé avant la fin d'une absence la raccourcit ou l'efface (`PresenceLib::update()`) :
		// Enregistrer le demande alors avant d'écrire.
		if($ePresence['absenceUntil'] !== NULL) {

			\Asset::js('hr', 'presence.js');

			$attributes['onrender'] = 'HrPresence.watchDeparture(this)';
			$attributes['data-absence-until'] = $ePresence['absenceUntil'];
			$attributes['data-absence-confirm'] = s("Les absences perdront les jours après le nouveau jour de départ, sauf ceux qu'une autre période couvre, et celles auxquelles il n'en reste aucun seront effacées. Enregistrer ?");

		}

		$h .= $form->openAjax('/hr/presence:doUpdate', $attributes);

			$h .= $form->hidden('structure', $ePresence['structure']);
			$h .= $form->hidden('id', $ePresence['id']);

			$h .= $form->group(
				s("Personne"),
				$ePresence['user']->getName()
			);

			$h .= $form->dynamicGroups($ePresence, ['from', 'to']);

			$h .= ContractUi::getFields($form, $eContract);

			$submit = $form->submit(s("Enregistrer"));
			$delete = '';

			// La suppression se fait d'ici : sur la fiche, la période n'a pas d'autre geste que son rang, qui
			// ouvre ce panneau. RH fermée, une période avec contrat ou absences ne s'efface pas
			// (`PresenceLib::isKeptByHr()`).
			if($ePresence['isKeptByHr'] === FALSE) {

				if($isLast) {
					$confirm = s("Supprimer la seule période de présence de cette personne ? Elle ne sera plus au planning, et ses absences seront effacées.");
				} else if($ePresence['absences'] > 0) {
					$confirm = p("Supprimer cette période de présence ? L'absence qui la touche perdra les jours de cette période, et sera effacée s'il ne lui en reste aucun.", "Supprimer cette période de présence ? Les {value} absences qui la touchent perdront les jours de cette période, et celles auxquelles il n'en reste aucun seront effacées.", $ePresence['absences']);
				} else {
					$confirm = s("Supprimer cette période de présence ?");
				}

				$delete = '<a data-ajax="/hr/presence:doDelete" post-structure="'.$ePresence['structure']['id'].'" post-id="'.$ePresence['id'].'" data-confirm="'.$confirm.'" class="btn btn-outline-primary">'.s("Supprimer").'</a>';

			}

			$h .= $form->group(
				content: \main\DesignUi::getActionBar($submit, $delete)
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-presence-update',
			title: s("Modifier la période de présence"),
			body: $h,
			close: 'reload'
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Presence::model()->describer($property, [
			'from' => s("Jour d'arrivée"),
			'to' => s("Jour de départ"),
			'user' => s("Personne"),
		]);

		switch($property) {

			case 'user' :
				$d->values = fn(Presence $e) => $e['cUser'] ?? $e->expects(['cUser']);
				break;

			case 'to' :
				$d->after = \util\FormUi::info(s("Laisser vide si le départ n'est pas connu."));
				break;


		}

		return $d;

	}

}
?>
