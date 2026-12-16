<?php
namespace shop;

class DepartmentUi {

	public function getManage(\shop\Shop $eShop, \Collection $cDepartment): string {

		$h = \main\DesignUi::getTitle('h2', s("Rayonnage"), '<div><a href="/shop/department:create?shop='.$eShop['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '. s("Nouveau rayon") .'</a></div>');

		if($cDepartment->empty()) {

			if($eShop->assertWrite()) {

				$h .= \main\DesignUi::getBlockEmpty(
					s("Aucun rayon sur cette boutique"),
					s("Classez les produits de la boutique par rayon, <i>Légumes</i> ou <i>Crèmerie</i> par exemple."),
					'<a href="/shop/department:create?shop='.$eShop['id'].'" class="btn btn-secondary">'.s("Ajouter un rayon").'</a>'
				);

			} else {
				$h .= '<div class="util-empty">'.s("Il n'y a pas de rayon configuré sur cette boutique.").'</div>';
			}

			return $h;

		}

		$h .= '<table class="table-unstyled tr-bordered">';
			$h .= '<tbody>';

			foreach($cDepartment as $eDepartment) {

				$h .= '<tr>';
					$h .= '<td class="td-min-content">';
						$h .= '<b>'.$eDepartment['position'].'.</b>';
					$h .= '</td>';
					$h .= '<td class="td-min-content">';
						$h .= \product\CategoryUi::getVignette($eDepartment, '2.5rem');
					$h .= '</td>';
					$h .= '<td>';
						$h .= $eDepartment->quick('name', encode($eDepartment['name']));
					$h .= '</td>';
					$h .= '<td class="td-min-content">';

						if($eDepartment['position'] > 1) {
							$h .= '<a data-ajax="/shop/department:doIncrementPosition" post-id="'.$eDepartment['id'].'" post-increment="-1" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('arrow-up').'</a>  ';
						} else {
							$h .= '<a class="btn btn-only-icon btn-sm disabled">'.\Asset::icon('arrow-up').'</a>  ';
						}

						if($eDepartment['position'] !== $cDepartment->count()) {
							$h .= '<a data-ajax="/shop/department:doIncrementPosition" post-id="'.$eDepartment['id'].'" post-increment="1" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('arrow-down').'</a>  ';
						} else {
							$h .= '<a class="btn btn-only-icon btn-sm disabled">'.\Asset::icon('arrow-down').'</a>  ';
						}

						$h .= '<a href="/shop/department:update?id='.$eDepartment['id'].'" class="btn btn-only-icon btn-sm btn-color-primary">';
							$h .= \Asset::icon('gear-fill');
						$h .= '</a> ';

						$h .= '<a data-ajax="/shop/department:doDelete" data-confirm="'. s("Supprimer ce rayon ?") .'" post-id="'.$eDepartment['id'].'" class="btn btn-only-icon btn-sm btn-outline-primary">';
							$h .= \Asset::icon('trash-fill');
						$h .= '</a>';

					$h .= '</td>';
				$h .= '</tr>';
			}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	public function create(\shop\Shop $eShop): \Panel {

		$eDepartment = new Department();

		$form = new \util\FormUi();

		$h = $form->openAjax('/shop/department:doCreate');

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('shop', $eShop['id']);
			$h .= $form->dynamicGroups($eDepartment, ['name*', 'icon']);
			$h .= $form->group(
				content: $form->submit(s("Ajouter"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-department-create',
			title: s("Ajouter un nouveau rayon"),
			body: $h
		);

	}

	public function update(Department $eDepartment): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/shop/department:doUpdate');

			$h .= $form->hidden('id', $eDepartment['id']);
			$h .= $form->dynamicGroups($eDepartment, ['name', 'icon']);
			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-department-update',
			title: s("Modifier un rayon"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Department::model()->describer($property, [
			'name' => s("Nom du rayon"),
			'icon' => s("Icône du rayon")
		]);

		switch($property) {

			case 'icon' :
				$d->field = new \product\CategoryUi()->getCategoryBuild();
				break;

		}

		return $d;

	}


}
?>
