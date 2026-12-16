<?php
namespace amap;

class AdminUi {

	/**
	 * Une AMAP par groupe de rangs, sous un intertitre qui la nomme : ses gérants à gauche, ses structures
	 * productrices à droite, chaque liste descendant sur autant de rangs qu'il en faut. Les deux listes n'ont
	 * rien à voir rang par rang, seule l'AMAP les réunit : au téléphone, où un rang devient une carte, chaque
	 * valeur redit sa colonne.
	 */
	public function getList(\Collection $cStructure, bool $isTabEnabled, bool $isExternalConnected): string {

		if($cStructure->empty()) {
			return '<div class="util-empty">'.s("Il n'y a aucune AMAP à afficher.").'</div>';
		}

		$h = '<table class="tbody-even util-table-stack util-list-cards">';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th colspan="2">'.s("Gérants").'</th>';
					$h .= '<th>'.s("Structures productrices").'</th>';
					$h .= '<th colspan="2">'.s("Comptes").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($cStructure as $eStructure) {

				$members = $eStructure['cMember']->makeArray(fn(\structure\Member $eMember) => $eMember);
				$producers = $eStructure['cProducer']->makeArray(fn(Producer $eProducer) => $eProducer);

				$nMember = count($members);
				$nProducer = count($producers);

				$h .= '<tbody>';

					$h .= '<tr class="tr-title">';
						$h .= '<td colspan="5">';
							$h .= '<a href="'.\structure\StructureUi::url($eStructure).'">'.encode($eStructure['name']).'</a>';
							if($eStructure['status'] === \structure\Structure::CLOSED) {
								$h .= ' <span class="badge badge-neutral badge-dot">'.s("Fermée").'</span>';
							}
						$h .= '</td>';
					$h .= '</tr>';

					for($row = 0; $row < max($nMember, $nProducer); $row++) {

						$h .= '<tr>';

							if($row < $nMember) {
								$h .= $this->getAccountCells($members[$row]['user'], s("Gérant"), $isTabEnabled, $isExternalConnected);
							} else {
								$h .= '<td></td><td></td>';
							}

							if($row < $nProducer) {

								$eStructureProducer = $producers[$row]['producer'];

								$h .= '<td data-label="'.s("Structure productrice").'">';
									$h .= '<a href="'.\structure\StructureUi::url($eStructureProducer).'">'.encode($eStructureProducer['name']).'</a>';
									if($eStructureProducer['status'] === \structure\Structure::CLOSED) {
										$h .= ' <span class="badge badge-neutral badge-dot">'.s("Fermée").'</span>';
									}
								$h .= '</td>';
								$h .= $this->getAccountCells($producers[$row]['user'], s("Compte"), $isTabEnabled, $isExternalConnected);

							} else {
								$h .= '<td></td><td></td><td></td>';
							}

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le compte et le geste qui le prend, aux conditions et par les routes de la liste des utilisateurs
	 * (`\user\AdminUi::displayUsers()`) : dans l'onglet sur un poste qui a ouvert les sessions d'onglet,
	 * dans tout le navigateur ailleurs, dont la production.
	 */
	protected function getAccountCells(\user\User $eUser, string $label, bool $isTabEnabled, bool $isExternalConnected): string {

		$h = '<td data-label="'.$label.'">';
			$h .= '<a href="/user/admin/?id='.$eUser['id'].'">'.$eUser->getName().'</a>';
		$h .= '</td>';
		$h .= '<td class="td-min-content">';
			if(
				$eUser['status'] === \user\User::ACTIVE and
				$eUser->acceptAdminAccess()
			) {
				if($isTabEnabled) {
					$h .= '<a data-ajax="/user/admin/agent:doLogin" post-user="'.$eUser['id'].'" class="btn btn-sm btn-outline-primary">'.s("Se connecter dans cet onglet").'</a>';
				} else {
					$h .= '<a '.attrs(\user\AdminUi::getLoginExternalAttributes($eUser, $isExternalConnected, 'btn btn-sm btn-outline-primary')).'>'.s("Prendre ce compte dans tout le navigateur").'</a>';
				}
			}
		$h .= '</td>';

		return $h;

	}

}
?>
