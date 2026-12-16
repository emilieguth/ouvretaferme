<?php
namespace amap;

/**
 * Les lignes d'un contrat : ce que le contrat met dans la vente de chaque adhérent.
 *
 * Une ligne porte le couple produit et catalogue, qui désigne au plus une offre, et c'est l'offre
 * qui tient le prix. Rien du produit n'est recopié : ni le libellé, ni le prix, ni la composition,
 * ni le conditionnement, qui restent lus là où ils se règlent.
 */
class ContractProductUi {

	/**
	 * `product.css` est posée ici parce que la ligne emprunte `ProductUi::getProfileIcon()`, dont le
	 * style en ligne ne porte que la couleur et les tailles : le cercle, le centrage du glyphe et son
	 * blanc vivent dans `.product-profile-icon`. Une feuille ne suit pas la méthode qui la suppose, et
	 * comme le CSS d'un package s'accumule en navigation ajax, l'oubli reste invisible à qui arrive
	 * d'un écran produit. Il n'apparaît que sur une arrivée directe.
	 */
	public function __construct() {

		\Asset::css('amap', 'contract.css');
		\Asset::css('product', 'product.css');
		\Asset::js('amap', 'contract.js');

	}

	/**
	 * Le panneau d'ajout ouvert depuis la marche des produits porte `origin=tunnel`, que ses deux
	 * formulaires renvoient : la ligne écrite se pose alors sur la marche, sans la recharger. La
	 * marche n'existe que du côté producteur, et ce qu'elle a déjà saisi d'un produit neuf complète
	 * l'adresse au clic (`AmapContract.openMore()`).
	 */
	public static function urlCreate(Contract $eContract, string $side = Contract::PRODUCER, bool $new = FALSE, bool $tunnel = FALSE): string {

		if($side === Contract::AMAP) {
			$origin = '&origin=amap';
		} else if($tunnel) {
			$origin = '&origin=tunnel';
		} else {
			$origin = '';
		}

		return '/amap/contract:createProduct?id='.$eContract['id'].$origin.($new ? '&new=1' : '');

	}

	public static function getTableId(Contract $eContract): string {
		return 'amap-contract-products-'.$eContract['id'];
	}

	public static function urlUpdate(ContractProduct $eContractProduct): string {
		return '/amap/contract:updateProduct?id='.$eContractProduct['id'];
	}

	/**
	 * Les produits du contrat qui ne se souscrivent ni ne se commandent, faute de taux de TVA
	 * (`Product::acceptVatRate()`). Le bouton ne paraît qu'à qui gère la structure productrice, seule à
	 * pouvoir régler le taux sur la fiche du produit.
	 */
	public function getVatRateMissing(Contract $eContract): string {

		$cContractProduct = $eContract['cContractProductVatRateMissing'];

		if($cContractProduct->empty()) {
			return '';
		}

		$number = $cContractProduct->count();
		$products = implode(', ', $cContractProduct->makeArray(fn(ContractProduct $eContractProduct) => encode($eContractProduct['product']['name'])));

		$h = '<div class="util-block-todo">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.match($eContract['profile']) {
					Contract::SEASON_BASKET => p("Vos adhérents ne peuvent pas souscrire au produit {products}.", "Vos adhérents ne peuvent pas souscrire aux produits {products}.", $number, ['products' => $products]),
					Contract::ORDER_BY_DATE => p("Vos adhérents ne peuvent pas commander le produit {products}.", "Vos adhérents ne peuvent pas commander les produits {products}.", $number, ['products' => $products])
				}.'</div>';
				$h .= '<div class="util-block-info-help">'.p("La TVA de ce produit n'est pas paramétrée.", "La TVA de ces produits n'est pas paramétrée.", $number).'</div>';
			$h .= '</div>';

			if($eContract['producer']['producer']->canManage()) {
				$h .= '<div class="util-block-info-actions">';
					$h .= '<a href="'.\product\ProductUi::url($cContractProduct->first()['product']).'" class="btn">'.p("Paramétrer sa TVA", "Paramétrer leur TVA", $number).'</a>';
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le brouillon qui ne se publiera pas tant que le total d'une distribution passe sous zéro
	 * (`Contract::getProductsTotalNegative()`), dit là où les produits se changent, avec la phrase
	 * que la publication refuserait. Un contrat déjà publié n'est pas concerné : la souscription
	 * garde ses propres refus.
	 */
	public function getTotalNegative(Contract $eContract): string {

		if(
			$eContract['status'] !== Contract::DRAFT or
			$eContract['cContractProductTotalNegative']->empty()
		) {
			return '';
		}

		$h = '<div class="util-block-todo">';
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-title">'.s("Vous ne pouvez pas encore publier ce contrat").'</div>';
				$h .= '<div class="util-block-info-help">'.ContractUi::getPublishRefusal($eContract, Contract::PUBLISH_REFUSED_NEGATIVE).'</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les produits du contrat, en lecture : la quantité se change ligne par ligne, dans le panneau
	 * qu'ouvre la roue, comme partout ailleurs dans le produit.
	 *
	 * La roue ne propose pas de retirer un produit qu'un engagement désigne (`productsEngaged`), ni
	 * le dernier d'un contrat ouvert (`productsRemovable`), tous deux posés par la page :
	 * `ContractProductLib::delete()` le refuserait.
	 */
	public function getLines(Contract $eContract, string $side = Contract::PRODUCER): string {

		$cContractProduct = $eContract['cContractProduct'];
		$writable = $eContract->assertCompose();

		$h = '<div id="'.self::getTableId($eContract).'">';

			$h .= \main\DesignUi::getTitle(
				'h3',
				ContractUi::getProductsTitle($eContract).($cContractProduct->empty() ? '' : ' '.\main\DesignUi::getCounter($cContractProduct->count())),
				($writable and $cContractProduct->notEmpty()) ? '<a href="'.self::urlCreate($eContract, $side).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.self::getCreateTitle().'</a>' : ''
			);

			if($cContractProduct->empty()) {

				if($writable) {
					$buttons = '<a href="'.self::urlCreate($eContract, $side).'" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.self::getCreateTitle().'</a>';
				} else if($side === Contract::AMAP) {
					$buttons = ContractUi::getProductsAwaited($eContract);
				} else {
					$buttons = '';
				}

				$h .= \main\DesignUi::getBlockEmpty(s("Ce contrat ne propose aucun produit"), s("Un adhérent souscrit à un produit du contrat, il en faut donc au moins un pour le publier."), $buttons, cta: $writable);

			} else {

				$quantity = ($eContract['profile'] === Contract::SEASON_BASKET);

				$h .= '<div class="util-table util-table-even amap-contract-products'.($quantity ? '' : ' amap-contract-products-order').' util-table-stack util-list-cards">';

					$h .= '<div class="util-table-head">';
						$h .= '<div>'.s("Produit").'</div>';
						if($quantity) {
							$h .= '<div class="text-end">'.s("Quantité").'</div>';
						} else {
							$h .= '<div class="text-end">'.s("Minimum par date").'</div>';
							$h .= '<div class="text-end">'.s("Maximum par date").'</div>';
						}
						$h .= '<div class="text-end">'.s("Prix").'</div>';
						$h .= '<div></div>';
					$h .= '</div>';

					foreach($cContractProduct as $eContractProduct) {
						$h .= $this->getLine($eContract, $eContractProduct, $quantity);
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getLine(Contract $eContract, ContractProduct $eContractProduct, bool $quantity): string {

		$eProduct = $eContractProduct['product'];
		$eCatalog = $eContractProduct['catalog'];

		$h = '<div class="util-table-row">';

			// Pas de `data-label` sur la colonne du sujet : sous 767 px les cellules empilées impriment
			// leur intitulé, et le nom du produit se lit seul.
			$h .= '<div>';
				$h .= '<div class="amap-contract-product">';
					$h .= \product\ProductUi::getProfileIcon($eProduct['profile'], '1.5rem');
					$h .= '<div>';
						$h .= '<b>'.encode($eProduct['name']).'</b>';
						$h .= self::getExample($eProduct);

						// Le catalogue est un renvoi vers lui, puisque c'est lui qui tient le prix. Une ligne
						// au prix de base n'a aucun catalogue à ouvrir. Le catalogue est celui de la ferme du
						// producteur, qui se gère sur www.
						if($eCatalog->empty()) {
							$h .= '<div class="util-annotation">'.s("Prix de base").'</div>';
						} else {
							$h .= '<div class="font-sm">'.self::getCatalogLink($eContract, $eCatalog).'</div>';
							if($eContractProduct['priceFromProduct']) {
								$h .= '<div class="util-annotation">'.s("Prix de base du produit, ce catalogue n'a pas d'offre active").'</div>';
							}
						}

					$h .= '</div>';
				$h .= '</div>';
			$h .= '</div>';

			// Le tiret plutôt qu'un zéro : une quantité ou une borne laissée vide est à l'adhérent.
			if($quantity) {
				$h .= '<div class="text-end" data-label="'.s("Quantité").'">';
					$h .= ($eContractProduct['number'] === NULL)
						? \util\TextUi::none()
						: s("{value} par distribution", \util\TextUi::number($eContractProduct['number'], NULL));
				$h .= '</div>';
			} else {
				foreach(['orderMin' => s("Minimum par date"), 'orderMax' => s("Maximum par date")] as $property => $label) {
					$h .= '<div class="text-end" data-label="'.$label.'">';
						$h .= ($eContractProduct[$property] === NULL)
							? \util\TextUi::none()
							: \util\TextUi::number($eContractProduct[$property], NULL);
					$h .= '</div>';
				}
			}

			$h .= '<div class="text-end" data-label="'.s("Prix").'">';
				$h .= self::getPrice($eContractProduct);
			$h .= '</div>';

			// La roue se pèse ligne par ligne et non sur le contrat : le référent qui compose ne reprend
			// pas une ligne que le producteur s'est gardée (`ContractProduct::canWrite()`).
			$h .= '<div class="text-end util-table-stack-action">';
				if($eContractProduct->assertUpdate()) {
					$h .= $this->getGear($eContract, $eContractProduct);
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getGear(Contract $eContract, ContractProduct $eContractProduct): string {

		$removable = (
			$eContract['productsRemovable'] and
			in_array($eContractProduct['product']['id'], $eContract['productsEngaged'], TRUE) === FALSE
		);

		$items = '<a href="'.self::urlUpdate($eContractProduct).'" class="dropdown-item">'.s("Modifier").'</a>';

		if($removable) {
			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<a data-ajax="/amap/contract:doDeleteProduct" post-id="'.$eContractProduct['id'].'" data-confirm="'.s("Retirer {value} du contrat ?", encode($eContractProduct['product']['name'])).'" class="dropdown-item">'.s("Retirer du contrat").'</a>';
		}

		return \main\DesignUi::getGear($items);

	}

	/** `$properties` sont les quantités du profil de la ligne (`ContractProductLib::getPropertiesQuantity()`). */
	public function update(ContractProduct $eContractProduct, array $properties): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/contract:doUpdateProduct');

			$h .= $form->hidden('id', $eContractProduct);

			$h .= $form->dynamicGroups($eContractProduct, $properties);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-contract-product-update',
			title: s("Modifier le produit du contrat"),
			subTitle: encode($eContractProduct['product']['name']),
			body: $h
		);

	}

	/**
	 * La troisième marche du tunnel : les produits du contrat et ceux qu'il peut recevoir, dans un
	 * tableau que la marche enregistre d'un coup. Chaque rang a sa case, cochée sur une ligne du
	 * contrat : cochée, la ligne part avec « Continuer » et `ContractProductLib::synchronize()`
	 * l'écrit, décochée, elle ne part pas et la même méthode la retire. Rien n'est écrit avant.
	 *
	 * Trois cas, que `ContractProductLib::fillCandidates()` tranche : sans aucun produit, la saisie
	 * d'un produit neuf est ouverte ; sous `ContractProduct::LIST_MAX`, chaque produit a son rang,
	 * puis le lien qui ouvre cette saisie ; au-delà, les lignes seules, puis la recherche, dont le
	 * dernier résultat ouvre la saisie au nom tapé.
	 *
	 * ⚠️ Les rangs postent les champs d'une ligne, `catalog` compris :
	 * `ContractProductLib::synchronize()` aligne la table sur ce qu'il reçoit, et une ligne postée
	 * sans son catalogue perdrait son prix à chaque passage dans le tunnel.
	 *
	 * La saisie poste par son propre formulaire, rendu après celui de la marche et jamais dedans : un
	 * formulaire imbriqué est retiré par le navigateur, et ses champs partiraient avec « Continuer ».
	 * Les champs de la saisie le nomment (`form`), ce qui les retire de celui de la marche.
	 */
	public function getTunnelLines(\structure\Structure $eStructure, Contract $eContract, \Collection $ccOffer, \product\Product $eProductNew): string {

		$writable = $eContract->assertUpdate();
		$quantity = ($eContract['profile'] === Contract::SEASON_BASKET);
		$cContractProduct = $eContract['cContractProductCandidate'];

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/contract:doUpdateProducts', [
			'id' => 'amap-contract-lines-form',
			'class' => 'onboarding-step is-current'
		]);

			$h .= '<h2>'.s("Quels produits proposez-vous ?").'</h2>';

			$h .= $form->hidden('id', $eContract);

			// La troisième marche sort par son enregistrement, et c'est le formulaire qui le dit.
			$h .= $form->hidden('origin', 'tunnel');

			$h .= '<div class="util-table util-table-even amap-contract-tunnel-lines'.($quantity ? '' : ' amap-contract-tunnel-lines-order').' amap-contract-tunnel-pick util-table-stack util-table-stack-compact">';

				$h .= '<div class="util-table-head">';
					$h .= '<div></div>';
					$h .= '<div>'.s("Produit").'</div>';
					$h .= '<div class="text-end">'.s("Prix").'</div>';
					// « par distribution » qualifie la colonne et non chaque champ : dans un addon, les
					// mêmes mots se répètent à chaque rang et prennent la place du nom du produit.
					if($quantity) {
						$h .= '<div>'.s("Quantité par distribution").'</div>';
					} else {
						$h .= '<div>'.s("Minimum par date").'</div>';
						$h .= '<div>'.s("Maximum par date").'</div>';
					}
					$h .= '<div></div>';
				$h .= '</div>';

				foreach($cContractProduct as $eContractProduct) {
					$h .= $this->getTunnelLine($form, $eContractProduct, $ccOffer, $writable, $quantity);
				}

				if($writable) {

					if($eContract['productsListed'] === FALSE) {
						$h .= $this->getTunnelSearch($form, $eContract, $quantity);
					} else if($cContractProduct->notEmpty()) {
						$h .= \main\DesignUi::getTableAdd(s("Créer un produit"), 'plus-circle', ['data-amap-contract-tunnel-open']);
					}

					// Ouverte d'emblée sur une marche sans produit, où elle est le seul geste, et alors
					// sans « Annuler », qui ne ramènerait à rien. Au-delà du seuil, la recherche reste le
					// seul geste même sans ligne, et c'est son dernier résultat qui ouvre la saisie.
					$h .= $this->getTunnelEntry($eContract, $eProductNew, $quantity, open: ($eContract['productsListed'] and $cContractProduct->empty()));

				}

			$h .= '</div>';

			// Le nœud que la ligne ajoutée redessine (`$viewTunnelLine`), présent même vide.
			$h .= '<div id="amap-contract-tunnel-negative">'.$this->getTotalNegative($eContract).'</div>';

			// Rien à continuer avec sur une marche sans rang coché : la marche suivante offrirait
			// « Publier le contrat » sous « 0 Produit au contrat », et `ContractLib::publish()`
			// refuserait ensuite. Le pied y est quand même, caché, pour que la première case cochée
			// (`AmapContract.checkLine()`) ou la première ligne ajoutée le montre sans redessiner la
			// marche. Un rang est coché d'emblée quand sa ligne existe.
			//
			// `$writable` garde aussi ce bouton, comme les autres gestes de la marche : elle s'ouvre sur
			// `canSelling()` alors que `Contract::canWrite()` demande d'être propriétaire, donc un compte
			// porteur du seul rôle commercial lirait ici un « Continuer » que `doUpdateProducts` refuse.
			if($writable) {
				$h .= '<div id="amap-contract-tunnel-footer"'.($eContract['cContractProduct']->empty() ? ' class="hide"' : '').'>';
					$h .= $form->dynamicGroup($eContract, 'description');
					$h .= ContractUi::getTunnelFooter($form->submit(s("Continuer").' '.\Asset::icon('arrow-right'), ['class' => 'btn btn-primary']));
				$h .= '</div>';
			}

		$h .= $form->close();

		if($writable) {
			$h .= new \util\FormUi()->open('amap-contract-tunnel-new', ['class' => 'hide']).'</form>';
		}

		// Les marches d'avant ne se rouvrent qu'à qui compose les lignes : le reste de la marche se lit
		// en lecture seule, et ses gestes s'y ferment avec `$writable`.
		return ContractUi::getTunnel(
			3,
			$writable ? ContractUi::getTunnelProfileTarget($eStructure, $eContract) + ContractUi::getTunnelPeriodTarget($eStructure, $eContract) : [],
			ContractUi::getTunnelSkip(ContractUi::urlContract($eStructure, $eContract), s("Laisser en brouillon")),
			$h,
			'',
			Contract::PRODUCER
		);

	}

	/**
	 * La ligne de saisie d'un produit neuf, au bas du tableau de la marche : son nom, son type, son
	 * prix de base et sa quantité, chacun dans la colonne de ce qu'il écrit, que « Ajouter » envoie à
	 * `doCreateNewProduct` sans quitter la marche (`AmapContract.createLine()`). « Plus de champs »
	 * ouvre le panneau de création sur ce qui est déjà saisi, pour l'unité, la TVA ou l'exemple de
	 * panier.
	 *
	 * « Ajouter » n'est pas un bouton d'envoi, et le formulaire nommé n'est pas un formulaire ajax :
	 * le cadriciel en ferait le contexte de la requête, et un refus, qui se pose dans les
	 * `data-wrapper` de son contexte, irait au bandeau faute d'en trouver dans un formulaire vide. Le
	 * contexte est la ligne, qui porte les siens. Le taux de TVA part caché, celui que le panneau
	 * propose d'abord.
	 */
	protected function getTunnelEntry(Contract $eContract, \product\Product $eProductNew, bool $quantity, bool $open): string {

		$form = new \util\FormUi();

		$attributes = ['form' => 'amap-contract-tunnel-new'];

		$eContractProduct = new ContractProduct([
			'contract' => $eContract,
			'number' => NULL,
			'orderMin' => NULL,
			'orderMax' => NULL
		]);

		$h = '<div class="util-table-row util-table-add-entry amap-contract-tunnel-entry'.($open ? '' : ' hide').'">';

			$h .= '<div data-wrapper="name profile unit vat">';
				$h .= $form->text('name', NULL, $attributes + ['placeholder' => s("Nom du produit")]);
				$h .= $form->select('profile', \product\ProductUi::p('profile')->values, NULL, $attributes + ['class' => 'mt-1', 'placeholder' => s("Type de produit")]);
				$h .= '<a class="font-sm d-inline-block mt-1" data-amap-contract-tunnel-more="'.self::urlCreate($eContract, new: TRUE, tunnel: TRUE).'">'.s("Plus de champs").'</a>';
			$h .= '</div>';

			// Au téléphone, le prix de base d'une commande par date se range comme le prix des rangs au-dessus
			// (`getTunnelLine()`). Celui d'une formule reste à côté de la quantité : ce sont deux champs d'une même
			// ligne de création, côte à côte comme Minimum et Maximum (arbitrage, 24/11).
			$h .= '<div'.($quantity ? '' : ' class="util-table-stack-block"').' data-label="'.s("Prix de base").'" data-wrapper="privatePrice">';
				$h .= $form->inputGroup(
					$form->number('privatePrice', NULL, $attributes + ['step' => 0.01, 'class' => 'form-number-short']).
					$form->unit('€')
				);
			$h .= '</div>';

			foreach($quantity ? ['number' => s("Quantité par distribution")] : ['orderMin' => s("Minimum par date"), 'orderMax' => s("Maximum par date")] as $property => $label) {

				$h .= '<div data-label="'.$label.'" data-wrapper="'.$property.'">';
					$h .= $form->dynamicField($eContractProduct, $property, function(\PropertyDescriber $d) use ($attributes) {
						$d->append = NULL;
						$d->after = NULL;
						$d->attributes = $attributes + ['class' => 'form-number-short'];
					});
				$h .= '</div>';

			}

			// Les champs cachés vont dans la dernière cellule : en tête, l'un d'eux serait la première
			// cellule de la ligne, et le nom perdrait l'alignement de sa colonne.
			$h .= '<div class="util-table-add-actions util-table-add-actions-below">';

				$h .= $form->hidden('id', $eContract, $attributes);
				$h .= $form->hidden('origin', 'tunnel', $attributes);

				if($eProductNew['structure']->hasVat()) {
					$h .= $form->hidden('vat', $eProductNew['vat'], $attributes);
				}

				$h .= $form->button(s("Ajouter"), ['class' => 'btn btn-primary', 'data-amap-contract-tunnel-create' => TRUE]);

				if($open === FALSE) {
					$h .= '<a class="btn btn-outline-primary" data-amap-contract-tunnel-cancel>'.s("Annuler").'</a>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La recherche qui ajoute une ligne à la marche, sous ses rangs quand les produits sont trop
	 * nombreux pour s'y lister. Un produit qu'aucune grille ne propose s'ajoute dès qu'il est choisi,
	 * au prix de base, et sa quantité se règle ensuite sur son rang ; les autres ouvrent le panneau
	 * d'ajout sur le produit choisi, où le prix se choisit (`AmapContract.addLine()`). Le dernier rang
	 * de la recherche ouvre la saisie d'un produit neuf au nom tapé.
	 *
	 * Le champ vit dans le formulaire de la marche, qui poste ses rangs en `product[<produit>]` : il
	 * porte donc un autre nom, sans quoi le produit choisi, posté avec « Continuer », remplacerait la
	 * liste des rangs.
	 */
	protected function getTunnelSearch(\util\FormUi $form, Contract $eContract, bool $quantity): string {

		[
			'query' => $query,
			'results' => $results
		] = $form->autocomplete('productAdded', '/amap/contract:queryProduct', [
			'id' => $eContract['id'],
			'new' => TRUE
		], NULL, [], FALSE, FALSE, [
			'id' => 'amap-contract-tunnel-product',
			'data-create-url' => self::urlCreate($eContract, tunnel: TRUE),
			'placeholder' => s("Tapez un nom de produit")
		]);

		$h = '<div class="util-table-row util-table-add-entry amap-contract-tunnel-search">';
			$h .= '<div class="amap-contract-tunnel-add" data-wrapper="product">'.$form->inputGroup($form->addon(\Asset::icon('box')).$query).$results.'</div>';
			$h .= str_repeat('<div></div>', $quantity ? 3 : 4);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les bornes d'une commande du produit, en clair : « de 2 à 6 par date », « au moins 2 par date »,
	 * « au plus 6 par date ». NULL sans borne.
	 */
	public static function getOrderBounds(ContractProduct $eContractProduct): ?string {

		$minimum = ($eContractProduct['orderMin'] === NULL) ? NULL : \util\TextUi::number($eContractProduct['orderMin'], NULL);
		$maximum = ($eContractProduct['orderMax'] === NULL) ? NULL : \util\TextUi::number($eContractProduct['orderMax'], NULL);

		if($minimum === NULL and $maximum === NULL) {
			return NULL;
		}

		if($maximum === NULL) {
			return s("au moins {value} par date", $minimum);
		}

		if($minimum === NULL) {
			return s("au plus {value} par date", $maximum);
		}

		if($minimum === $maximum) {
			return s("exactement {value} par date", $maximum);
		}

		return s("de {minimum} à {maximum} par date", ['minimum' => $minimum, 'maximum' => $maximum]);

	}

	/**
	 * Le prix d'une ligne, dans l'unité de son produit. Un tiret dit qu'aucune offre ne répond au
	 * couple produit et catalogue, ce qu'un zéro ferait passer pour la gratuité.
	 */
	public static function getPrice(ContractProduct $eContractProduct): string {

		if($eContractProduct['price'] === NULL) {
			return \util\TextUi::none();
		}

		return \util\TextUi::money($eContractProduct['price']).\product\UnitUi::getBy($eContractProduct['product']['unit']);

	}

	/**
	 * Le catalogue en renvoi vers lui, sur la structure du producteur, qui le gère sur www : la ligne
	 * de produit (`getLine()`) et la relecture d'un brouillon (`ContractUi::getRules()`).
	 */
	public static function getCatalogLink(Contract $eContract, \catalog\Catalog $eCatalog): string {
		return '<a href="'.\user\PassageUi::urlRelative(\structure\StructureUi::urlSellingCatalog($eContract['producer']['producer']).'?catalog='.$eCatalog['id']).'"'.\user\PassageUi::getNavigation().'>'.encode($eCatalog['name']).'</a>';
	}

	/**
	 * Le nom d'une formule avec la quantité qu'une part contient, comme les conditions du contrat
	 * l'écrivent (`ContractUi::getTermsFormula()`), à côté du prix de la part que l'écran annonce. Une
	 * ligne sans quantité, ou à une unité par part, ne dit que son nom : son prix est alors celui du
	 * produit, et « × 1 » n'apprendrait rien à l'adhérent.
	 */
	public static function getName(ContractProduct $eContractProduct): string {

		$h = encode($eContractProduct['product']['name']);

		if($eContractProduct['number'] !== NULL and (float)$eContractProduct['number'] !== 1.0) {
			$h .= '&nbsp;×&nbsp;'.\util\TextUi::number($eContractProduct['number'], NULL);
		}

		return $h;

	}

	/**
	 * Le panneau d'ajout et les deux portes de l'onglet qui l'ouvrent, au même libellé.
	 */
	protected static function getCreateTitle(): string {
		return s("Ajouter un produit au contrat");
	}

	/**
	 * L'exemple de panier d'une formule composée, sous son nom, au même libellé partout où il se lit.
	 * Les lignes viennent de `ContractProductLib::fillIngredients()`, qui laisse vide la liste d'une
	 * formule sans composition et celle d'une composition cachée aux adhérents sur leurs écrans.
	 *
	 * Une quantité sans unité passe devant le nom, « 2 × Boîte de six œufs » : derrière, elle se lirait
	 * comme une partie du nom.
	 */
	public static function getExample(\product\Product $eProduct): string {

		if($eProduct['cItemIngredient']->empty()) {
			return '';
		}

		return '<div class="util-annotation">'.s("Exemple de panier").' · '.encode(self::getExampleText($eProduct)).'</div>';

	}

	/**
	 * Les lignes de l'exemple en texte brut, sans libellé.
	 */
	public static function getExampleText(\product\Product $eProduct): string {
		return self::getCompositionText($eProduct['cItemIngredient']);
	}

	/**
	 * Les lignes d'une composition en texte brut, comme l'exemple de panier : le contenu d'une formule
	 * composée à une date, sur le panneau du producteur, la carte de l'adhérent et la feuille. Sans
	 * `$quantities`, les noms seuls, quand le producteur cache les quantités de la date à ses adhérents.
	 */
	public static function getCompositionText(\Collection $cItem, bool $quantities = TRUE): string {

		return implode(', ', $cItem->makeArray(function(\selling\Item $eItem) use($quantities) {

			if($quantities === FALSE) {
				return $eItem['name'];
			}

			$number = $eItem['number'] * ($eItem['packaging'] ?? 1);

			return $eItem['unit']->empty()
				? \util\TextUi::number($number, NULL).' × '.$eItem['name']
				: $eItem['name'].' '.\product\UnitUi::getValue($number, $eItem['unit'], short: TRUE);

		}));

	}

	/**
	 * Le rang d'une ligne que le panneau ou la saisie vient d'écrire, indexé comme les rangs de la
	 * marche, par l'identifiant du produit : il se pose parmi eux sans que la marche se redessine.
	 */
	public function getTunnelLineAdded(Contract $eContract, ContractProduct $eContractProduct, \Collection $ccOffer): string {
		return $this->getTunnelLine(new \util\FormUi(), $eContractProduct, $ccOffer, $eContract->assertUpdate(), $eContract['profile'] === Contract::SEASON_BASKET);
	}

	/**
	 * Un rang de la marche, indexé par l'identifiant de son produit, sur une ligne du contrat comme
	 * sur un produit à cocher : l'unicité `contract, product` du schéma en fait la clé que
	 * `synchronize()` relit. Les champs d'un rang décoché partent désactivés, pour qu'un champ que
	 * le navigateur juge invalide ne bloque pas « Continuer » (`AmapContract.checkLine()`).
	 */
	protected function getTunnelLine(\util\FormUi $form, ContractProduct $eContractProduct, \Collection $ccOffer, bool $writable, bool $quantity): string {

		$eProduct = $eContractProduct['product'];
		$index = $eProduct['id'];
		$checked = $eContractProduct->exists();

		$h = '<div class="util-table-row amap-contract-line">';

			if($writable) {
				$h .= \main\DesignUi::getCheckbox('div', '<label>'.$form->inputCheckbox('product['.$index.']', $eProduct['id'], ['checked' => $checked]).'</label>');
			} else {
				$h .= '<div></div>';
			}

			// Pas de `data-label` sur la colonne du sujet, la règle de `util-table-stack` : sous 767 px
			// les cellules empilées impriment leur intitulé, et le nom du produit se lit seul.
			// Sans champ de quantité, c'est elle qui reçoit les refus du produit et du catalogue.
			$h .= $quantity ? '<div>' : '<div data-wrapper="product['.$index.'] catalog['.$index.']">';
				$h .= '<div class="amap-contract-product">';
					$h .= \product\ProductUi::getProfileIcon($eProduct['profile'], '1.5rem');
					$h .= '<div>';
						$h .= '<b>'.encode($eProduct['name']).'</b>';
						$h .= self::getExample($eProduct);
					$h .= '</div>';
				$h .= '</div>';
			$h .= '</div>';

			// Au téléphone, le prix prend sa rangée, et les champs du rang passent sur la suivante : à la suite, le prix et
			// les deux bornes d'une commande par date ne tiennent pas sur 360 px, et la rangée se couperait entre elles. La
			// quantité d'une formule se range comme le Minimum, pour que les deux marches se lisent de la même façon.
			$h .= '<div class="text-end util-table-stack-block" data-label="'.s("Prix").'">';
				$h .= $this->getTunnelPrice($form, $eContractProduct, $ccOffer, $index, $writable and $checked);
			$h .= '</div>';

			// Le libellé de repli reprend l'intitulé de la colonne : sous 767 px l'en-tête part et la
			// valeur se lit seule, donc elle doit dire de quoi elle est la quantité. Le refus du produit
			// et du catalogue se pose sous la quantité d'une formule, qui est le champ du rang, et sous
			// le nom du produit d'une commande par date, dont les deux bornes sont facultatives.
			if($quantity) {
				$h .= $this->getTunnelNumber($form, $eContractProduct, 'number', $index, $writable, $checked, s("Quantité par distribution"), 'product['.$index.'] catalog['.$index.'] ');
			} else {
				$h .= $this->getTunnelNumber($form, $eContractProduct, 'orderMin', $index, $writable, $checked, s("Minimum par date"));
				$h .= $this->getTunnelNumber($form, $eContractProduct, 'orderMax', $index, $writable, $checked, s("Maximum par date"));
			}

			$h .= '<div></div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le prix d'un rang : celui de la ligne, lu, ou le choix entre le prix de base et chaque grille
	 * qui porte le produit (`offered`, posé par `ContractProductLib::fillOffered()`), comme le panneau
	 * d'ajout le propose (`getPriceField()`). Le catalogue part avec le rang dans les deux cas, caché
	 * quand il ne se choisit pas.
	 */
	protected function getTunnelPrice(\util\FormUi $form, ContractProduct $eContractProduct, \Collection $ccOffer, int $index, bool $enabled): string {

		$eProduct = $eContractProduct['product'];
		$eCatalog = $eContractProduct['catalog'];

		$attributes = $enabled ? [] : ['disabled' => 'disabled'];

		if($eProduct['offered'] === FALSE) {
			return self::getPrice($eContractProduct).$form->hidden('catalog['.$index.']', $eCatalog->empty() ? '' : $eCatalog, $attributes);
		}

		$unit = \product\UnitUi::getBy($eProduct['unit']);

		$values = [
			'' => ($eProduct['privatePrice'] === NULL)
				? s("Prix de base, à fixer")
				: s("{price} · prix de base", ['price' => \util\TextUi::money($eProduct['privatePrice']).$unit])
		];

		foreach($ccOffer as $catalogId => $cOffer) {

			if($cOffer->offsetExists($eProduct['id'])) {

				$eOffer = $cOffer[$eProduct['id']];

				$values[$catalogId] = s("{price} · {catalog}", ['price' => \util\TextUi::money($eOffer['price']).$unit, 'catalog' => $eOffer['catalog']['name']]);

			}

		}

		// La grille de la ligne reste choisie quand elle ne propose plus le produit : sans elle, le
		// select retomberait sur le prix de base, et « Continuer » changerait le prix de la ligne sans
		// un mot, là où `ContractProduct::catalog.attached` refuse et le dit.
		if($eCatalog->notEmpty() and array_key_exists($eCatalog['id'], $values) === FALSE) {
			$values[$eCatalog['id']] = $eCatalog['name'];
		}

		return $form->select('catalog['.$index.']', $values, $eCatalog->empty() ? '' : $eCatalog['id'], $attributes + ['required' => TRUE]);

	}

	protected function getTunnelNumber(\util\FormUi $form, ContractProduct $eContractProduct, string $property, int $index, bool $writable, bool $enabled, string $label, string $wrapper = ''): string {

		$h = '<div class="amap-contract-line-quantity" data-label="'.$label.'">';

			if($writable === FALSE) {

				// Une valeur figée est du texte et non un champ désactivé (arbitrage du 26/09) : la
				// dernière marche la rend déjà ainsi, et l'intitulé de la colonne dit ce qu'elle compte
				// pour toute la colonne. Le tiret plutôt qu'un zéro : une valeur vide est à l'adhérent.
				$h .= ($eContractProduct[$property] === NULL)
					? \util\TextUi::none()
					: \util\TextUi::number($eContractProduct[$property], NULL);

			} else {

				// `nested: TRUE` pose `form-group-nested`, qui soustrait le groupe au
				// `display: grid; grid-column-gap: 1rem` que `form.css:621` applique à tout
				// `.form-columns div.form-group`. Sans lui, la grille du formulaire se superpose à
				// celle du tableau : la cellule prend une colonne de libellé qu'elle n'utilise pas, et
				// le champ cesse de tomber sous son en-tête.
				//
				// `dynamicField()` pose le pas, le minimum et le maximum de la colonne. La quantité d'une
				// formule et les deux bornes d'une commande par date portent l'unité courte du produit,
				// comme une ligne de l'exemple de panier (`getIngredientLine()`) : la colonne est trop
				// étroite pour la forme longue des panneaux (`getBoundsUnit()`).
				$unit = \product\UnitUi::getSingular($eContractProduct['product']['unit'], short: TRUE);

				$h .= $form->group(
					content: $form->dynamicField($eContractProduct, $property.'['.$index.']', function(\PropertyDescriber $d) use ($unit, $enabled) {
						$d->append = NULL;
						$d->unit = ($unit === '') ? NULL : encode($unit);
						$d->after = NULL;
						$d->attributes = ['class' => 'form-number-short'] + ($enabled ? [] : ['disabled' => 'disabled']);
					}),
					attributes: ['data-wrapper' => $wrapper.$property.'['.$index.']'],
					nested: TRUE
				);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau d'ajout : choisir un produit que la structure a déjà, ou le créer maintenant.
	 *
	 * Deux chemins exclusifs (`tabs-exclusive`), un formulaire chacun sur sa propre action, avec ses
	 * champs, son `build()` et ses messages : `doCreateProduct` pour le produit existant,
	 * `doCreateNewProduct` pour le nouveau. Sans produit à rattacher, parce que la structure n'en a
	 * aucun ou que le contrat les porte tous, la création vient seule.
	 *
	 * Le référent qui compose n'a que le premier chemin, sans onglets. Sans produit à rattacher, il
	 * lit qu'il n'y a rien à ajouter, puisque créer le produit reste au producteur.
	 *
	 * Dans le premier chemin, les prix proposés sont les offres que le producteur détient **sur ce
	 * produit**, le prix de base compris : le script rejoue le second champ quand le premier change.
	 *
	 * Les deux formulaires portent le côté d'où le panneau s'ouvre (`origin`, posé par `urlCreate()`),
	 * que leur action relit pour ramener à l'onglet Produits de ce côté.
	 *
	 * `$properties` sont les quantités du profil de la ligne (`ContractProductLib::getPropertiesQuantity()`),
	 * que les deux formulaires demandent.
	 */
	public function create(Contract $eContract, ContractProduct $eContractProduct, array $properties, \Collection $cProduct, \Collection $ccOffer, \Collection $cUnit, \product\Product $eProductNew): \Panel {

		// Créer un produit reste au producteur (`doCreateNewProduct`) : le bureau ou le référent qui
		// compose (`Contract::canCompose()`) n'a que les produits existants.
		$create = $eContract->assertUpdate();

		if($cProduct->empty() and $create === FALSE) {
			$body = \main\DesignUi::getBlockEmpty(
				s("Aucun produit à ajouter"),
				s("{value} n'a aucun produit vendu aux particuliers à ajouter à ce contrat.", encode($eContract['producer']['producer']['name']))
			);
		} else if($cProduct->empty()) {
			$body = $this->getCreateProduct($eContract, $eContractProduct, $properties, $cUnit, $eProductNew);
		} else if($create === FALSE) {
			$body = $this->getCreateForm($eContract, $eContractProduct, $properties, $ccOffer);
		} else {

			$body = '<div class="tabs tabs-h tabs-exclusive">';
				$body .= '<div class="tabs-item tabs-form">';
					$body .= \main\DesignUi::getTabItem('existing', s("Produit existant"), TRUE);
					$body .= \main\DesignUi::getTabItem('new', s("Nouveau produit"));
				$body .= '</div>';
				$body .= '<div class="tabs-panel">';
					$body .= '<div class="tab-panel selected" data-tab="existing">';
						$body .= '<fieldset>'.$this->getCreateForm($eContract, $eContractProduct, $properties, $ccOffer).'</fieldset>';
					$body .= '</div>';
					$body .= '<div class="tab-panel" data-tab="new">';
						$body .= '<fieldset disabled>'.$this->getCreateProduct($eContract, $eContractProduct, $properties, $cUnit, $eProductNew).'</fieldset>';
					$body .= '</div>';
				$body .= '</div>';
			$body .= '</div>';

		}

		return new \Panel(
			id: 'panel-contract-product-create',
			title: self::getCreateTitle(),
			subTitle: encode($eContract['name']),
			body: $body
		);

	}

	/**
	 * Créer le produit sans quitter le contrat : son nom, ce qu'il est, son unité et son prix, puis
	 * la ligne qui le porte.
	 *
	 * Le nom et l'unité sont ceux du cadriciel, `dynamicGroup()` les rendant tels que le produit les
	 * décrit. Le profil et le prix sont écrits ici : leur describer sert l'écran du produit, où le
	 * prix ouvre la remise et les paliers et le profil un déroulant assorti d'une note sur les
	 * produits composés, tous deux appelant des gestes de `product.js`. Un panneau qui demande le
	 * minimum pour poser une ligne n'a que faire de cette machinerie, et le reste, la photo, la
	 * description, le stock, se règle ensuite sur la fiche du produit. Les libellés, eux, restent
	 * ceux du describer dans les quatre cas.
	 */
	protected function getCreateProduct(Contract $eContract, ContractProduct $eContractProduct, array $properties, \Collection $cUnit, \product\Product $eProductNew): string {

		$form = new \util\FormUi();

		// Le produit neuf que les champs du cadriciel lisent, tel que `ContractProductLib::getNewProduct()`
		// l'écrira : le nom se nomme d'après le rattachement (« Nom de la variante » sur une variante),
		// l'unité tire sa liste de l'élément, et le taux de TVA part de celui de la structure. Le nom,
		// le type et le prix sont ceux que la saisie de la marche a passés au panneau, vides sinon, comme
		// la quantité ou les bornes que `$eContractProduct` porte.
		$eProduct = clone $eProductNew;
		$eProduct->merge([
			'variantOf' => new \product\Product(),
			'cUnit' => $cUnit,
			'unit' => new \product\Unit()
		]);

		$h = $form->openAjax('/amap/contract:doCreateNewProduct');

			$h .= $form->hidden('id', $eContract);
			$h .= $form->hidden('origin', GET('origin'));

			$h .= $form->dynamicGroup($eProduct, 'name');

			$profiles = [];

			foreach(\product\ProductUi::p('profile')->values as $value => $label) {
				$profiles[$value] = \product\ProductUi::getProfileIcon($value, '1.25rem').'  '.$label;
			}

			// `required` évite l'option « Aucun » que `radios()` ajoute d'office : la colonne est non
			// nulle, et aucun profil ne se devine d'un nom de produit.
			$h .= $form->group(
				label: \product\ProductUi::p('profile')->label,
				content: $form->radios('profile', $profiles, $eProduct['profile'], ['required' => TRUE, 'columns' => 2]),
				attributes: ['data-wrapper' => 'profile']
			);

			$h .= $this->getIngredientsField($form, $eContract);

			$h .= $form->dynamicGroup($eProduct, 'unit');

			// Le prix reçu de la ligne de saisie garde deux décimales au moins, et toutes celles qu'il porte
			// au-delà, comme le prix d'un article à la caisse (`selling\MerchantUi`) : rendu tel quel, le
			// flottant montrerait « 4,8 ».
			$price = $eProduct['privatePrice'];
			$priceInput = ($price === NULL) ? NULL : number_format($price, max(2, strlen(substr(strrchr((string)$price, '.'), 1))), '.', '');

			$h .= $form->group(
				label: s("Prix de base du produit"),
				content: $form->inputGroup(
					$form->number('privatePrice', $priceInput, ['step' => 0.01]).
					$form->unit('€')
				),
				attributes: ['data-wrapper' => 'privatePrice']
			);

			if($eProduct['structure']->hasVat()) {
				$h .= $form->dynamicGroup($eProduct, 'vat');
			}

			// Les bornes portent l'unité du produit créé, et non celle du produit existant que la même
			// ligne porte quand l'autre onglet s'ouvre sur lui.
			$boundsUnit = fn(\PropertyDescriber $d) => $d->append = fn(\util\FormUi $form) => self::getBoundsUnit($form, $eProduct);

			$h .= $form->dynamicGroups($eContractProduct, $properties, [
				'orderMin' => $boundsUnit,
				'orderMax' => $boundsUnit
			]);

			$h .= $form->group(content: $form->submit(s("Créer le produit et l'ajouter au contrat")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * L'exemple de panier d'un panier composé, facultatif : les produits de la structure, cherchés par
	 * l'autocomplétion du cadriciel, une ligne et sa quantité par produit choisi. Le groupe ne se
	 * montre que sur le profil « Produit composé » (`static/css/contract.css`) ; ailleurs ses champs
	 * partent quand même, et `ContractProductLib::createFromNewProduct()` ne les lit pas.
	 *
	 * Un panier ne contient pas d'autre panier : la recherche écarte les produits composés, que
	 * l'étape `product.composition` de la ligne refuserait.
	 *
	 * Un produit qui manque se crée depuis le dernier rang de la recherche, par-dessus le panneau de
	 * la formule. La création reçoit l'identifiant du champ, et c'est dans ce champ qu'elle pose le
	 * produit créé : `AmapContract.addIngredient()` en fait alors une ligne, comme d'un produit choisi.
	 */
	protected function getIngredientsField(\util\FormUi $form, Contract $eContract): string {

		$id = 'amap-contract-ingredient-search';

		[
			'query' => $query,
			'results' => $results
		] = $form->autocomplete('ingredient', '/product/product:query', [
			'structure' => $eContract['producer']['producer']['id'],
			'withComposition' => FALSE,
			'new' => TRUE,
			'autocomplete' => $id
		], NULL, [], FALSE, FALSE, [
			'id' => $id,
			'data-ingredient-url' => '/amap/contract:createProductIngredient?id='.$eContract['id'],
			'placeholder' => s("Chercher un produit")
		]);

		$h = '<div class="util-table amap-contract-composition" id="amap-contract-composition"></div>';
		$h .= $form->inputGroup($form->addon(\Asset::icon('search')).$query).$results;

		return $form->group(
			label: s("Exemple de panier"),
			content: $h,
			attributes: [
				'class' => 'amap-contract-ingredients',
				'data-wrapper' => 'ingredients'
			]
		);

	}

	/**
	 * Une ligne de l'exemple de panier : le produit, sa quantité dans son unité, et la croix qui la
	 * retire. Les refus sur la ligne se nomment d'après le produit, qui l'indexe, et chacun tombe dans
	 * sa cellule : le message s'ajoute sous le champ sans devenir une quatrième cellule de la grille,
	 * qui déplacerait la croix.
	 */
	public function getIngredientLine(\util\FormUi $form, \product\Product $eProduct): string {

		$unit = \product\UnitUi::getSingular($eProduct['unit'], short: TRUE);

		$h = '<div class="util-table-row amap-contract-ingredient" data-product="'.$eProduct['id'].'">';

			$h .= '<div data-wrapper="product['.$eProduct['id'].']"><b>'.encode($eProduct->getName(withPrincipal: TRUE)).'</b></div>';

			$h .= '<div data-wrapper="number['.$eProduct['id'].']">';
				$number = $form->number('ingredients['.$eProduct['id'].']', NULL, ['step' => 'any', 'min' => 0]);
				$h .= ($unit === '') ? $number : $form->inputGroup($number.$form->unit($unit));
			$h .= '</div>';

			$h .= '<div class="text-end">';
				$h .= '<a class="btn btn-sm btn-outline-primary amap-contract-ingredient-remove">'.\Asset::icon('x-lg').' '.s("Retirer").'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getCreateForm(Contract $eContract, ContractProduct $eContractProduct, array $properties, \Collection $ccOffer): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/amap/contract:doCreateProduct', ['id' => 'amap-contract-product-create']);

			$h .= $form->hidden('id', $eContract);
			$h .= $form->hidden('origin', GET('origin'));

			$h .= $form->dynamicGroup($eContractProduct, 'product', function(\PropertyDescriber $d) use ($eContract) {
				$d->attributes = ['data-catalogs-url' => '/amap/contract:createProductPrice?id='.$eContract['id']];
			});

			$h .= '<div id="amap-contract-product-price">';
				$h .= $this->getPriceField($form, $eContractProduct, $ccOffer);
			$h .= '</div>';

			$h .= $form->dynamicGroups($eContractProduct, $properties);

			$h .= $form->group(content: $form->submit(s("Ajouter au contrat")));

		$h .= $form->close();

		return $h;

	}

	/**
	 * Les prix possibles pour le produit choisi : le prix de base, et une offre par catalogue qui le
	 * porte. Le catalogue vide **est** une valeur, et non l'absence de choix : il veut dire « le prix
	 * de base du produit, sans grille ».
	 */
	public function getPriceField(\util\FormUi $form, ContractProduct $eContractProduct, \Collection $ccOffer): string {

		$eProduct = $eContractProduct['product'];

		if($eProduct->empty()) {
			return '';
		}

		$values = [
			'' => '<b>'.s("Prix de base du produit").'</b> '.($eProduct['privatePrice'] === NULL ? '' : \util\TextUi::money($eProduct['privatePrice']))
		];

		foreach($ccOffer as $catalogId => $cOffer) {

			if($cOffer->offsetExists($eProduct['id']) === FALSE) {
				continue;
			}

			$eOffer = $cOffer[$eProduct['id']];

			$values[$catalogId] = '<b>'.encode($eOffer['catalog']['name']).'</b> '.\util\TextUi::money($eOffer['price']);

		}

		$h = '';

		// L'exemple d'un panier composé se lit sous le produit choisi, le seul que ce champ remplace
		// quand le choix change.
		if($eProduct['cItemIngredient']->notEmpty()) {
			$h .= $form->group(content: self::getExample($eProduct));
		}

		// Un choix qui n'a qu'une réponse n'en est pas un : sans offre sur ce produit, le prix de base
		// part caché et se lit sous le produit, dans la forme de la ligne du contrat (`getPrice()`).
		if(count($values) === 1) {

			$h .= $form->hidden('catalog', '');

			$price = ($eProduct['privatePrice'] === NULL)
				? s("Ce produit n'a pas encore de prix de base.")
				: s("Au prix de base du produit, {value}.", '<b>'.\util\TextUi::money($eProduct['privatePrice']).\product\UnitUi::getBy($eProduct['unit']).'</b>');

			$h .= $form->group(content: '<div>'.$price.'</div>', attributes: ['data-wrapper' => 'catalog']);

			return $h;

		}

		$h .= $form->group(
			label: ContractProductUi::p('catalog')->label,
			content: $form->radios('catalog', $values, $eContractProduct['catalog']->empty() ? '' : $eContractProduct['catalog']['id'], ['required' => TRUE]),
			attributes: ['data-wrapper' => 'catalog']
		);

		return $h;

	}

	/**
	 * Les résultats de la recherche du champ Produit, la famille d'une variante dans son nom : une
	 * structure range souvent plusieurs produits sous le même nom, que seuls la famille, la vignette,
	 * l'unité et les détails distinguent. `offered` dit à la marche si le produit se choisit sur une
	 * grille (`getTunnelSearch()`), et `unit` donne au panneau d'ajout l'unité des bornes du produit
	 * choisi (`AmapContract.refreshBoundsUnit()`), en texte : le script la pose par `textContent`.
	 */
	public static function getAutocompleteResults(\Collection $cProduct): array {

		return $cProduct->makeArray(fn(\product\Product $eProduct) => \product\ProductUi::getAutocomplete($eProduct, withPrincipal: TRUE) + [
			'offered' => $eProduct['offered'],
			'unit' => \product\UnitUi::getSingular($eProduct['unit'])
		]);

	}

	/**
	 * Le dernier rang de la recherche de la marche : il ouvre la saisie d'un produit neuf sous les
	 * rangs, au nom tapé, comme la création d'un produit ouverte depuis sa recherche
	 * (`\product\ProductUi::getAutocompleteCreate()`). Il ne choisit aucun produit : sa valeur est
	 * `new`, la forme des autres recherches qui ouvrent une création
	 * (`\network\ProducerUi::getCreateAutocomplete()`), que lit `AmapContract.openEntry()`.
	 */
	public static function getAutocompleteCreate(string $query): array {

		$item = \Asset::icon('plus-circle');
		$item .= '<div>'.(($query === '') ? s("Créer un produit") : s("Créer le produit « {value} »", encode($query))).'</div>';

		return [
			'class' => 'autocomplete-link',
			'value' => 'new',
			'itemText' => $query,
			'itemHtml' => $item
		];

	}

	/**
	 * L'unité de vente d'une borne de panneau, en suffixe et en toutes lettres, comme la quantité porte
	 * « par distribution ». La closure du describer pose le groupe même sans unité : le panneau d'ajout
	 * y met ou retire l'unité quand le produit choisi ou l'unité du produit neuf change
	 * (`AmapContract.refreshBoundsUnit()`).
	 */
	protected static function getBoundsUnit(\util\FormUi $form, \product\Product $eProduct): string {

		if($eProduct->empty() or $eProduct['unit']->empty()) {
			return '';
		}

		return $form->addon(\product\UnitUi::getSingular($eProduct['unit']));

	}

	public static function p(string $property): \PropertyDescriber {

		$d = ContractProduct::model()->describer($property, [
			'product' => s("Produit"),
			'catalog' => s("Prix retenu"),
			'number' => s("Quantité"),
			'orderMin' => s("Minimum par date"),
			'orderMax' => s("Maximum par date")
		]);

		switch($property) {

			// La recherche ne propose que les produits que le contrat peut recevoir (`queryProduct`).
			case 'product' :
				new \product\ProductUi()->query($d);
				$d->autocompleteUrl = '/amap/contract:queryProduct';
				$d->autocompleteBody = fn(\util\FormUi $form, ContractProduct $e) => ['id' => $e['contract']['id']];
				$d->autocompleteResults = fn(\product\Product $e) => \product\ProductUi::getAutocomplete($e, withPrincipal: TRUE);
				break;

			case 'number' :
				$d->append = s("par distribution");
				break;

			case 'orderMin' :
				$d->append = fn(\util\FormUi $form, ContractProduct $e) => self::getBoundsUnit($form, $e['product']);
				$d->after = \util\FormUi::info(s("Si le champ reste vide, l'adhérent commande la quantité qu'il veut."));
				break;

			case 'orderMax' :
				$d->append = fn(\util\FormUi $form, ContractProduct $e) => self::getBoundsUnit($form, $e['product']);
				$d->after = \util\FormUi::info(s("Si le champ reste vide, l'adhérent n'a pas de maximum."));
				break;

		}

		return $d;

	}

}
?>
