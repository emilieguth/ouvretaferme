<?php
namespace quotation;

/**
 * Les filières d'un groupe : celles de Ouvretaferme, et les siennes.
 *
 * Le nom de cette classe est imposé par le cadriciel — dynamicGroup() compose
 * \<package>\<Module>Ui — elle échappe donc au suffixe Ai.
 */
class SectorUi {

	/**
	 * Le libellé d'une filière.
	 *
	 * Une filière de Ouvretaferme comme celle d'un groupe porte son nom en base : il
	 * n'y a plus de libellé traduit à retrouver depuis une valeur d'enum.
	 */
	public static function getLabel(Sector $eSector): string {
		return encode($eSector['name']);
	}

	/**
	 * Le libellé du champ des filières suivies, note comprise.
	 *
	 * `FormUi::group()` insère son libellé brut dans le `<label>` : la note y reprend la
	 * place que `$d->labelAfter` lui donnait avant que le describer disparaisse avec la
	 * colonne. Posée après le champ, elle tomberait pleine largeur, les retraits de
	 * `.form-info` ne se déclenchant qu'après un `.form-control`.
	 */
	public static function getFollowLabel(): string {

		return s("Vos productions").\util\FormUi::info(s("Nous ne vous demanderons que les prix des productions que vous cochez. Vous pourrez en ajouter ou en retirer quand vous voulez."));

	}

	/**
	 * Les filières qu'une ferme déclare suivre, en une seule liste.
	 *
	 * Celles d'un groupe portent son nom en marque : la ferme déclare ce qu'elle
	 * produit sans avoir à se demander qui le lui demande, et la marque dit d'où vient
	 * la question quand elle n'est pas de Ouvretaferme.
	 *
	 * checkboxes() n'échappe pas le libellé, la marque y voyage donc telle quelle,
	 * comme la vignette d'espèce du panneau de masquage.
	 */
	public static function getFollowField(\util\FormUi $form, \Collection $cSector, array $followed): string {

		$values = [];

		foreach($cSector as $eSector) {

			$values[$eSector['id']] = $eSector['community']->empty() ?
				encode($eSector['name']) :
				encode($eSector['name']).' <span class="badge">'.encode($eSector['community']['name']).'</span>';

		}

		// ⚠️ `postEmpty` : sans lui, tout décocher ne poste rien et la liste des filières
		// suivies resterait celle d'avant, sans que l'écran puisse se vider.
		return $form->checkboxes('sector[]', $values, $followed, ['all' => FALSE, 'columns' => 2, 'postEmpty' => TRUE]);

	}

	/** Le titre des filières dans les réglages, qui porte leur ajout comme celui du rayonnage d'une boutique. */
	public function getSectorsTitle(\structure\Structure $eStructureCommunity): string {

		$h = \main\DesignUi::getTitle('h2', s("Filières"), '<div><a href="/quotation/community:createSector?id='.$eStructureCommunity['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Nouvelle filière").'</a></div>');

		return $h;

	}

	/**
	 * L'onglet des filières du groupe.
	 *
	 * Les six de Ouvretaferme et les siennes dans la même liste, dans l'ordre qui
	 * s'impose à tous : les partagées d'abord, puis les siennes dans l'ordre où il les
	 * a créées. Il n'y a pas de tri à faire ici, la collection arrive rangée.
	 */
	public function getTab(\structure\Structure $eStructureCommunity, \Collection $cSector, array $quotations): string {

		$h = \main\DesignUi::getCallout('info', s("Une filière désactivée disparaît des écrans de saisie de prix de votre groupe."));

		$h .= '<table class="tr-even">';
			$h .= '<thead><tr>';
				$h .= '<th>'.s("Filière").'</th>';
				$h .= '<th class="text-end">'.s("Cotations").'</th>';
				$h .= '<th></th>';
			$h .= '</tr></thead>';
			$h .= '<tbody>';

			foreach($cSector as $eSector) {

				$h .= '<tr>';

					$h .= '<td>';

						$h .= $eSector['disabled'] ?
							'<s class="color-muted">'.self::getLabel($eSector).'</s>' :
							self::getLabel($eSector);

						// La marque derrière le nom et non dans sa propre colonne : elle
						// qualifie ce nom-là, et une colonne à elle la posait à 781 px de lui.
						if($eSector['community']->empty()) {
							$h .= ' <span class="badge">'.s("Ouvretaferme").'</span>';
						}

					$h .= '</td>';

					$h .= '<td class="text-end">'.$quotations[$eSector['id']].'</td>';

					$h .= '<td class="td-min-content">'.$this->getAction($eStructureCommunity, $eSector).'</td>';

				$h .= '</tr>';

			}

			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * Ce qu'un groupe peut faire d'une filière : retirer la sienne, éteindre celle de
	 * Ouvretaferme.
	 */
	private function getAction(\structure\Structure $eStructureCommunity, Sector $eSector): string {

		if($eSector['community']->notEmpty()) {

			return '<a data-ajax="/quotation/community:doDeleteSector" post-id="'.$eStructureCommunity['id'].'" post-sector="'.$eSector['id'].'" class="btn btn-only-icon btn-outline-primary" data-confirm="'.s("Cette filière ne sera plus proposée aux fermes du groupe. Confirmez-vous ?").'">'.\Asset::icon('trash').'</a>';

		}

		if($eSector['disabled']) {
			return '<a data-ajax="/quotation/community:doEnableSector" post-id="'.$eStructureCommunity['id'].'" post-sector="'.$eSector['id'].'" class="btn btn-outline-primary">'.s("Réactiver").'</a>';
		}

		return '<a data-ajax="/quotation/community:doDisableSector" post-id="'.$eStructureCommunity['id'].'" post-sector="'.$eSector['id'].'" class="btn btn-outline-primary">'.s("Désactiver").'</a>';

	}

	public function create(\structure\Structure $eStructureCommunity): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/quotation/community:doCreateSector');

			$h .= $form->hidden('id', $eStructureCommunity['id']);
			$h .= $form->dynamicGroup(new Sector(), 'name');
			$h .= $form->group(content: $form->submit(s("Ajouter")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-quotation-community-sector-create',
			title: s("Ajouter une filière"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Sector::model()->describer($property, [
			'name' => s("Nom"),
		]);

		switch($property) {

			case 'name' :
				$d->placeholder = s("Viande");
				break;

		}

		return $d;

	}

}
?>
