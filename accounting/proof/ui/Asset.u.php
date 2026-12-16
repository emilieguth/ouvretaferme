<?php
namespace proof;

/**
 * L'onglet « Justificatifs » de la fiche d'une immobilisation (IM-1) ne montre que les documents du
 * bien : ceux de ses écritures se lisent sur leurs lignes, dans l'onglet des écritures, comme au livre
 * journal. Sans document, l'onglet ne garde que son état vide, qui porte le dépôt (planche 19, K).
 */
class AssetUi {

	public function __construct() {

		\Asset::css('proof', 'proof.css');
		\Asset::js('main', 'listPress.js');
		\Asset::js('proof', 'proof.js');

	}

	/**
	 * « + Ajouter », à droite des onglets de la fiche, sur l'onglet « Justificatifs » seul : ailleurs,
	 * rien ne dirait ce qu'il ajoute. Le panneau qu'il ouvre cherche et dépose à la fois.
	 */
	public function getAdd(\asset\Asset $eAsset): string {

		if(self::canWrite($eAsset) === FALSE) {
			return '';
		}

		return '<a href="'.self::urlAttach($eAsset).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter").'</a>';

	}

	public function getProofs(\asset\Asset $eAsset, \Collection $cProofAsset): string {

		if($cProofAsset->empty()) {
			return $this->getEmpty($eAsset);
		}

		$rows = '';

		foreach($cProofAsset as $eProofAsset) {
			$rows .= $this->getRow($eProofAsset['proof'], $this->getGear($eProofAsset));
		}

		return $this->getTable($rows);

	}

	protected function getEmpty(\asset\Asset $eAsset): string {

		$buttons = '';
		if(self::canWrite($eAsset)) {
			$buttons = '<a href="'.self::urlAttach($eAsset).'" class="btn btn-primary">'.\Asset::icon('cloud-upload').' '.s("Déposer des justificatifs").'</a>';
		}

		return \main\DesignUi::getBlockEmpty(
			s("Aucun justificatif pour cette immobilisation"),
			$eAsset->isVehicle() ?
				s("Déposez la carte grise du véhicule.") :
				s("Déposez la garantie ou la notice de ce bien."),
			$buttons
		);

	}

	protected function getTable(string $rows): string {

		$h = '<table class="tr-even">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="hide-sm-down">'.s("Date de dépôt").'</th>';
					$h .= '<th>'.s("Justificatif").'</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>'.$rows.'</tbody>';
		$h .= '</table>';

		return $h;

	}

	protected function getRow(Proof $eProof, string $gear): string {

		$date = \util\DateUi::numeric($eProof['createdAt'], \util\DateUi::DATE);

		$h = '<tr>';
			$h .= '<td class="td-min-content hide-sm-down">'.$date.'</td>';
			$h .= '<td>';
				$h .= '<a href="'.ProofUi::url($eProof).'" class="proof-name">'.\Asset::icon(ProofUi::getIconName($eProof['type'], $eProof['files'])).' '.ProofUi::getOriginMark($eProof).encode(ProofUi::getName($eProof)).'</a>';
				$h .= '<div class="util-annotation hide-md-up">'.$date.'</div>';
			$h .= '</td>';
			$h .= '<td class="td-min-content text-end">'.$gear.'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Un document de l'immobilisation se détache sans panneau : il n'y a rien à peser, il revient à
	 * rattacher. Le bien s'ouvre par son nom, la roue ne le propose pas une seconde fois.
	 */
	public function getGear(Asset $eProofAsset): string {

		if($eProofAsset->assertDelete() === FALSE) {
			return '';
		}

		$items = '<a data-ajax="'.\structure\StructureUi::urlConnected('/proof/proof:doDetachAsset').'" post-id="'.$eProofAsset['id'].'" data-confirm="'.s("Annuler le rapprochement de ce justificatif avec l'immobilisation ?").'" class="dropdown-item">'.s("Annuler le rapprochement").'</a>';

		return \main\DesignUi::getGear($items, s("Rapprochement"));

	}

	protected static function canWrite(\asset\Asset $eAsset): bool {

		return new Asset(['asset' => $eAsset])->assertCreate();

	}

	public static function urlAsset(\asset\Asset $eAsset): string {
		return \structure\StructureUi::urlConnected('/immobilisation/'.$eAsset['id']);
	}

	public static function urlAttach(\asset\Asset $eAsset): string {
		return \structure\StructureUi::urlConnected('/proof/proof:attachAsset').'&asset='.$eAsset['id'];
	}

}
?>
