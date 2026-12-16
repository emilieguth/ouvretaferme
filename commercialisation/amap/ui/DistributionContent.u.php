<?php
namespace amap;

class DistributionContentUi {

	public static function getPanelId(): string {
		return 'panel-amap-distribution-content';
	}

	/** `$eContract` est celui de la fiche qui ouvre le panneau, que le geste reposte pour la redessiner bornée à ce contrat. */
	public static function url(Producer $eProducer, Distribution $eDistribution, Contract $eContract = new Contract(), bool $fromPrevious = FALSE): string {
		return '/amap/index:content?id='.$eProducer['producer']['id'].'&producer='.$eProducer['id'].'&distribution='.$eDistribution['id'].($eContract->empty() ? '' : '&contract='.$eContract['id']).($fromPrevious ? '&from=previous' : '');
	}

	/**
	 * Le panneau du contenu d'une date, une ligne par formule de ses paniers de saison. Une formule
	 * simple a son champ, rempli de ce que `DistributionContentLib::fillDraft()` a retenu ; une formule
	 * composée lit sa composition de la date, et mène à l'écran où elle se change, celui du produit.
	 * Sans composition, elle montre le texte écrit plus tôt pour cette date, que lisent les adhérents
	 * tant que la composition manque, sans pouvoir le changer : son contenu est désormais sa
	 * composition.
	 *
	 * « Repartir du » rouvre le même panneau sur la date d'avant sans rien écrire : le producteur
	 * retouche la semaine passée au lieu de tout retaper, et rien n'est perdu tant qu'il n'enregistre
	 * pas. Sur une date dont toutes les formules sont composées, rien ne s'enregistre, et le panneau
	 * n'a ni formulaire ni bouton.
	 *
	 * Sous les formules, quand l'une est composée, le producteur choisit si ses adhérents lisent les
	 * quantités de cette date (`getQuantitiesRow()`), hors du formulaire : le choix vaut dès le geste,
	 * et le panneau garde les quantités.
	 */
	public function update(Producer $eProducer, Distribution $eDistribution, DistributionHolder $eDistributionHolder, Contract $eContract = new Contract()): \Panel {

		$form = new \util\FormUi();

		$h = '';

		if($eDistribution['eDistributionPrevious']->notEmpty()) {
			$h .= '<a href="'.self::url($eProducer, $eDistribution, $eContract, fromPrevious: TRUE).'" class="btn btn-outline-primary btn-sm mb-2">'.\Asset::icon('arrow-repeat').' '.s("Repartir du {value}", lcfirst(DistributionUi::getDistributionTitle($eDistribution['eDistributionPrevious']))).'</a>';
		}

		$fields = '';
		$composed = FALSE;

		foreach($eDistribution['cContractProductContent'] as $contractProductId => $eContractProduct) {

			// Deux contrats peuvent reprendre le même produit : le contrat se nomme alors sous la formule.
			$label = encode($eContractProduct['product']['name']);

			if($eDistribution['contentContracts'] > 1) {
				$label .= '<br/><span class="util-annotation">'.encode($eContractProduct['contract']['name']).'</span>';
			}

			if($eContractProduct['product']->isComposed()) {
				$composed = TRUE;
				$fields .= $form->group($label, $this->getComposition($eDistribution, $eContractProduct), ['data-wrapper' => 'composition['.$contractProductId.']', 'for' => FALSE]);
				continue;
			}

			$eDistributionContentDraft = $eContractProduct['eDistributionContentDraft'];

			$eDistributionContent = new DistributionContent([
				'content' => $eDistributionContentDraft->empty() ? NULL : $eDistributionContentDraft['content']
			]);

			$fields .= $form->dynamicGroup($eDistributionContent, 'content', function(\PropertyDescriber $d) use($contractProductId, $label) {
				$d->label = $label;
				$d->name = 'content['.$contractProductId.']';
				$d->wrapper = 'content['.$contractProductId.']';
			});

		}

		// Sans formulaire, les lignes gardent le gabarit à deux colonnes que `FormUi::open()` pose sur un formulaire
		if($eDistribution['contentWritable'] === FALSE) {

			$h .= '<div class="form-columns form-columns-33 form-columns-xs">'.$fields.'</div>';

		} else {

			$h .= $form->openAjax('/amap/index:doContent');

				$h .= $form->hidden('id', $eProducer['producer']);
				$h .= $form->hidden('producer', $eProducer);
				$h .= $form->hidden('distribution', $eDistribution);

				if($eContract->notEmpty()) {
					$h .= $form->hidden('contract', $eContract);
				}

				$h .= $fields;

				$h .= $form->submit(s("Enregistrer"));

			$h .= $form->close();

		}

		if($composed) {
			$h .= '<div class="util-cards util-cards-1 mt-2">';
				$h .= \main\DesignUi::getDeckFold(self::getQuantitiesRow($eDistributionHolder));
			$h .= '</div>';
		}

		return new \Panel(
			id: self::getPanelId(),
			title: s("Le contenu du {value}", lcfirst(DistributionUi::getDistributionTitle($eDistribution))),
			subTitle: \structure\StructureUi::getPanelHeader($eProducer['amap']),
			body: $h
		);

	}

	/**
	 * L'interrupteur des quantités de la date, que la réponse du geste redessine seul, comme les
	 * e-mails du producteur (`ProducerUi::getEmailRow()`).
	 */
	public static function getQuantitiesRow(DistributionHolder $eDistributionHolder): string {

		$attributes = [
			'data-ajax' => '/amap/index:doUpdateContentQuantities',
			'post-id' => $eDistributionHolder['producer']['producer']['id'],
			'post-producer' => $eDistributionHolder['producer']['id'],
			'post-distribution' => $eDistributionHolder['distribution']['id'],
			// `post-content-quantities` et non `post-contentQuantities` : `Element.post()` (`lime.js`) remonte le tiret en majuscule.
			'post-content-quantities' => $eDistributionHolder['contentQuantities'] ? 0 : 1
		];

		$h = '<div class="util-deck-row" id="'.self::getQuantitiesRowId($eDistributionHolder).'">';
			$h .= '<div class="util-deck-row-name">'.DistributionHolderUi::p('contentQuantities')->label.'</div>';
			$h .= '<div class="util-deck-aside">'.\util\TextUi::switch($attributes, $eDistributionHolder['contentQuantities'], textOn: s("Oui"), textOff: s("Non")).'</div>';
		$h .= '</div>';

		return $h;

	}

	public static function getQuantitiesRowId(DistributionHolder $eDistributionHolder): string {
		return 'amap-distribution-quantities-'.$eDistributionHolder['id'];
	}

	/**
	 * Ce que le panneau montre d'une formule composée à la place d'un champ : sa composition de la
	 * date, que le producteur lit même s'il la cache à ses adhérents, ou ce qui en tient lieu.
	 */
	protected function getComposition(Distribution $eDistribution, ContractProduct $eContractProduct): string {

		$eProduct = $eContractProduct['product'];

		if($eProduct['cItemIngredient']->notEmpty()) {

			$h = '<div>'.encode(ContractProductUi::getCompositionText($eProduct['cItemIngredient'])).'</div>';

			if($eProduct['compositionVisibility'] !== \product\Product::PUBLIC) {
				$h .= '<div class="util-annotation">'.s("Les adhérents ne voient pas cette composition.").'</div>';
			}

			$h .= '<a href="'.\product\ProductUi::url($eProduct).'">'.s("Modifier la composition").'</a>';

			return $h;

		}

		$h = '<div class="color-muted">'.s("Pas de composition connue au {value}", \util\DateUi::textual($eDistribution['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH)).'</div>';

		if($eDistribution['cDistributionContent']->offsetExists($eContractProduct['id'])) {
			$h .= '<div class="mt-1">'.\util\TextUi::multiline($eDistribution['cDistributionContent'][$eContractProduct['id']]['content']).'</div>';
			$h .= '<div class="util-annotation mb-1">'.s("Les adhérents lisent ce texte, écrit pour cette date avant la composition.").'</div>';
		}

		$h .= '<a href="'.\product\ProductUi::url($eProduct).'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter la composition").'</a>';

		return $h;

	}

	/**
	 * Ce que l'adhérent lit du contenu d'une ligne de sa carte, et l'e-mail de la distribution avec
	 * elle, posé par `DistributionContentLib::fillHome()` : le contenu écrit, sinon la composition de
	 * sa formule, sans ses quantités si le producteur les cache à cette date, rien si aucun des deux ne
	 * se lit.
	 */
	public static function getMemberContent(SubscriptionDistribution $eSubscriptionDistribution): ?string {

		if($eSubscriptionDistribution['eDistributionContent']->notEmpty()) {
			return $eSubscriptionDistribution['eDistributionContent']['content'];
		}

		$cItemIngredient = $eSubscriptionDistribution['subscription']['product']['cItemIngredient'];

		return $cItemIngredient->empty() ? NULL : ContractProductUi::getCompositionText($cItemIngredient, $eSubscriptionDistribution['contentQuantities']);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = DistributionContent::model()->describer($property, [
			'content' => s("Contenu de la livraison"),
		]);

		switch($property) {

			case 'content' :
				$d->attributes = ['rows' => 3];
				break;

		}

		return $d;

	}

}
?>
