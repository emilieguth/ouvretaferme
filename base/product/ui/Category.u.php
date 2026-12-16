<?php
namespace product;

class CategoryUi {

	public static function getVignette(\Element $eCategory, string $size): string {

		\Asset::css('product', 'category.css');

		$eCategory->expects(['icon']);

		if($eCategory['icon'] === NULL) {
			return '';
		}

		$h = '<div class="category-vignette" style="'.\media\MediaUi::getSquareCss($size).';">';

		$h .= '<svg width="100%" height="100%"><use xlink:href="'.\Asset::getPath('product', 'categories.svg', 'image').'#'.strtolower($eCategory['icon']).'"/></svg>';

		$h .= '</div>';

		return $h;


	}

	public function getManage(\structure\Structure $eStructure, \Collection $cCategory): string {

		$h = '';

		if($cCategory->empty()) {

			$h .= \main\DesignUi::getBlockEmpty(
				s("Aucune catégorie de produits"),
				s("Vous pouvez créer des catégories de produits pour afficher vos produits de manière groupée sur votre page d'administration et sur les boutiques en ligne. À vous de définir les catégories les plus adaptées pour votre production !").' '.s("Par exemple, si vous cultivez des légumes et vendez des plants potagers, vous pouvez créer une catégorie <i>Légumes</i> et une catégorie <i>Plants potagers</i>."),
				'<a href="/product/category:create?structure='.$eStructure['id'].'" class="btn btn-outline-primary">'.s("Créer une première catégorie").'</a>'
			);

		} else {

			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						if($cCategory->count() >= 2 ) {
							$h .= '<th colspan="2">'.s("Position").'</th>';
						}
						$h .= '<th></th>';
						$h .= '<th>'.self::p('name')->label.'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

				foreach($cCategory as $eCategory) {

					$h .= '<tr>';

						if($cCategory->count() > 1) {

							$h .= '<td class="td-min-content">';
								$h .= '<b>'.$eCategory['position'].'.</b>';
							$h .= '</td>';
							$h .= '<td class="td-min-content">';

								if($eCategory['position'] > 1) {
									$h .= '<a data-ajax="/product/category:doIncrementPosition" post-id="'.$eCategory['id'].'" post-increment="-1" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('arrow-up').'</a> ';
								} else {
									$h .= '<a class="btn btn-only-icon btn-sm disabled">'.\Asset::icon('arrow-up').'</a> ';
								}

								if($eCategory['position'] !== $cCategory->count()) {
									$h .= '<a data-ajax="/product/category:doIncrementPosition" post-id="'.$eCategory['id'].'" post-increment="1" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('arrow-down').'</a> ';
								} else {
									$h .= '<a class="btn btn-only-icon btn-sm disabled">'.\Asset::icon('arrow-down').'</a> ';
								}
							$h .= '</td>';

						}
						$h .= '<td class="td-min-content">';
							$h .= self::getVignette($eCategory, '2.5rem');
						$h .= '</td>';
						$h .= '<td>';
							$h .= encode($eCategory['name']);
						$h .= '</td>';
						$h .= '<td class="text-end" style="white-space: nowrap">';

							if($eCategory->canWrite()) {

								$h .= '<a href="/product/category:update?id='.$eCategory['id'].'" class="btn btn-only-icon btn-sm btn-color-primary">';
									$h .= \Asset::icon('gear-fill');
								$h .= '</a> ';

								$h .= '<a data-ajax="/product/category:doDelete" data-confirm="'.s("En supprimant cette catégorie, les produits qui s'y trouvent n'auront plus de catégorie. Continuer ?").'" post-id="'.$eCategory['id'].'" class="btn btn-only-icon btn-sm btn-outline-primary">';
									$h .= \Asset::icon('trash-fill');
								$h .= '</a>';

							}

						$h .= '</td>';
					$h .= '</tr>';
				}
				$h .= '</tbody>';
			$h .= '</table>';

		}

		return $h;

	}

	public function create(\structure\Structure $eStructure): \Panel {

		$eCategory = new Category();

		$form = new \util\FormUi();

		$h = $form->openAjax('/product/category:doCreate');

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->dynamicGroups($eCategory, ['name*', 'icon']);
			$h .= $form->group(
				content: $form->submit(s("Ajouter"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-category-create',
			title: s("Ajouter une nouvelle catégorie de produits"),
			body: $h,
			close: 'reload'
		);

	}

	public function update(Category $eCategory): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/product/category:doUpdate');

			$h .= $form->hidden('id', $eCategory['id']);
			$h .= $form->dynamicGroups($eCategory, ['name', 'icon']);
			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-category-update',
			title: s("Modifier une catégorie de produits"),
			body: $h,
			close: 'reload'
		);

	}

	public function getCategoryBuild(): \Closure {

		return function(\util\FormUi $form, \Element $e) {

			\Asset::css('product', 'category.css');

			$selectedIcon = $e->empty() ? NULL : $e['icon'];

			$h = '<div class="category-vignette-wrapper">';

				$h .= '<label class="category-vignette-icon">';
					$h .= s("Aucune");
					$h .= $form->inputRadio('icon', '', selectedValue: $selectedIcon, attributes: ['class' => 'hide']);
				$h .= '</label>';

				foreach(Category::getIcons() as $icon) {

					$h .= '<label class="category-vignette-icon">';
						$h .= \product\CategoryUi::getVignette(new Category(['icon' => $icon]), '3rem');
						$h .= $form->inputRadio('icon', $icon, selectedValue: $selectedIcon, attributes: ['class' => 'hide']);
					$h .= '</label>';

				}

			$h .= '</div>';

			return $h;

		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Category::model()->describer($property, [
			'name' => s("Nom de la catégorie"),
			'icon' => s("Icône de la catégorie"),
			'fqn' => s("Nom qualifié")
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
