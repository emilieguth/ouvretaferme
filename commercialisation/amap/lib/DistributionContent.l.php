<?php
namespace amap;

/**
 * Ce que contient le panier d'une formule à une date, écrit par le producteur qui tient la date et lu
 * par l'adhérent sur sa carte, puis par le collectif sur la feuille de distribution.
 *
 * Une ligne n'existe que si un contenu est écrit : un champ vidé la retire, et l'adhérent ne lit que
 * ce qui est écrit. Seules les formules d'un panier de saison en portent : une commande par date dit
 * déjà ce qu'elle apporte, produit par produit.
 *
 * Une ligne n'a ni `structure` ni `status` : la borne multi-tenant passe par la formule, dont le
 * contrat pointe le rattachement, et toutes les lectures d'ici partent d'un rattachement ou d'une
 * distribution déjà bornés par la page.
 */
class DistributionContentLib extends DistributionContentCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['content'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['content'];
	}

	/**
	 * Sur chaque distribution que le producteur tient, ce que le pli lit de son contenu :
	 * - `cContractProductContent`, les formules de ses paniers de saison publiés qui couvrent la date,
	 *   indexées par identifiant et rangées comme leur contrat (`compareByContract()`) ;
	 * - `cContractProductWithoutComposition`, celles d'un produit composé qu'aucune composition ne
	 *   couvre ce jour-là (`\selling\SaleLib::getHasIngredientsByDates()`) ;
	 * - `cDistributionContent`, le contenu écrit, indexé par formule, celui d'une formule composée
	 *   compris : l'adhérent le lit tant que la composition manque ;
	 * - `contentContracts`, le nombre de contrats de ces formules : à plus d'un, le panneau nomme le
	 *   contrat sous la formule, deux contrats pouvant reprendre le même produit ;
	 * - `contentWritable`, si l'une des formules est simple : seule une formule simple a un contenu à
	 *   écrire, celui d'une formule composée est sa composition ;
	 * - `contentUnwritten`, le nombre de formules simples sans contenu écrit ;
	 * - `contentReadFrom`, le jour à partir duquel l'adhérent le lit, tant qu'il est à venir : nul
	 *   une fois ce jour venu, ou quand le producteur n'a pas réglé de délai et que le contenu se lit
	 *   dès qu'il est écrit ;
	 * - `contentState`, ce que la bande du pli en dit (`DistributionContent::TO_ANNOUNCE`, `WRITTEN`
	 *   ou `ANNOUNCED`), nul sur une date qu'aucun panier de saison ne couvre. Une date reste à
	 *   annoncer tant qu'une formule simple n'a pas de contenu ou qu'une formule composée n'a pas de
	 *   composition ; le texte d'une formule composée n'y compte pas.
	 *
	 * Trois requêtes pour toute la pile, quel que soit le nombre de dates.
	 */
	public static function fillByProducer(Producer $eProducer, \Collection $cDistribution): void {

		$eProducer->expects(['contentAnnouncedDays']);

		$cContractProduct = self::getSeasonBaskets(new \Collection([$eProducer]), [Contract::OPEN]);

		$cDistributionContent = ($cContractProduct->empty() or $cDistribution->empty()) ? new \Collection() : DistributionContent::model()
			->select(DistributionContent::getSelection())
			->whereDistribution('IN', $cDistribution)
			->whereContractProduct('IN', $cContractProduct)
			->getCollection();

		$ingredients = \selling\SaleLib::getHasIngredientsByDates(
			$cContractProduct->getColumnCollection('product')->find(fn(\product\Product $eProduct) => $eProduct->isComposed()),
			array_unique($cDistribution->makeArray(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate']))
		);

		foreach($cDistribution as $eDistribution) {

			$deliveryDate = $eDistribution['shopDate']['deliveryDate'];

			$eDistribution['cContractProductContent'] = self::findByDate($cContractProduct, $deliveryDate);

			$eDistribution['cContractProductWithoutComposition'] = $eDistribution['cContractProductContent']->find(fn(ContractProduct $eContractProduct) => (
				$eContractProduct['product']->isComposed() and
				$ingredients[$eContractProduct['product']['id']][$deliveryDate] === FALSE
			));

			$eDistribution['cDistributionContent'] = new \Collection();

			$eDistribution['contentContracts'] = count(array_unique($eDistribution['cContractProductContent']->getColumnCollection('contract')->getIds()));

			$eDistribution['contentWritable'] = $eDistribution['cContractProductContent']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->isComposed() === FALSE)->notEmpty();

			$eDistribution['contentReadFrom'] = NULL;

			if($eProducer['contentAnnouncedDays'] !== NULL) {

				$readFrom = new \DateTimeImmutable($deliveryDate)->modify('-'.$eProducer['contentAnnouncedDays'].' days')->format('Y-m-d');

				if($readFrom > \Clock::date()) {
					$eDistribution['contentReadFrom'] = $readFrom;
				}

			}

		}

		// La pile vient de la page sans clé imposée : les dates se retrouvent ici par leur identifiant.
		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[$eDistribution['id']] = $eDistribution;
		}

		foreach($cDistributionContent as $eDistributionContent) {

			$eDistribution = $distributions[$eDistributionContent['distribution']['id']];

			// Une formule dont le contrat ne couvre plus la date garde sa ligne sans qu'elle se lise : le
			// contrat a été raccourci après coup, et la date n'est plus servie par lui.
			if($eDistribution['cContractProductContent']->offsetExists($eDistributionContent['contractProduct']['id'])) {
				$eDistribution['cDistributionContent'][$eDistributionContent['contractProduct']['id']] = $eDistributionContent;
			}

		}

		foreach($cDistribution as $eDistribution) {

			$cDistributionContentDate = $eDistribution['cDistributionContent'];

			$eDistribution['contentUnwritten'] = $eDistribution['cContractProductContent']->find(fn(ContractProduct $eContractProduct) => (
				$eContractProduct['product']->isComposed() === FALSE and
				$cDistributionContentDate->offsetExists($eContractProduct['id']) === FALSE
			))->count();

			if($eDistribution['cContractProductContent']->empty()) {
				$eDistribution['contentState'] = NULL;
			} else if($eDistribution['contentUnwritten'] > 0 or $eDistribution['cContractProductWithoutComposition']->notEmpty()) {
				$eDistribution['contentState'] = DistributionContent::TO_ANNOUNCE;
			} else if($eDistribution['contentReadFrom'] !== NULL) {
				$eDistribution['contentState'] = DistributionContent::WRITTEN;
			} else {
				$eDistribution['contentState'] = DistributionContent::ANNOUNCED;
			}

		}

	}

	/**
	 * Ce dont le panneau part, sur une date déjà passée par `fillByProducer()` :
	 * - `eDistributionPrevious`, la dernière date d'avant où l'une de ses formules simples a un
	 *   contenu, vide s'il n'y en a pas, et c'est elle que « Repartir du » nomme ;
	 * - sur chaque formule simple, `eDistributionContentDraft`, le contenu qui remplit son champ :
	 *   celui de la date, à défaut celui de la date d'avant, vide sinon. `$fromPrevious` saute le
	 *   premier, c'est le geste « Repartir du » ;
	 * - sur le produit de chaque formule composée, la composition de la date (`cItemIngredient`) et
	 *   sa visibilité, celle que le producteur lit même cachée à ses adhérents.
	 *
	 * Une date annulée ne compte pas : son contenu n'a été lu par personne.
	 */
	public static function fillDraft(Distribution $eDistribution, bool $fromPrevious): void {

		$eDistribution->expects(['shopDate' => ['deliveryDate'], 'cContractProductContent']);

		$deliveryDate = $eDistribution['shopDate']['deliveryDate'];

		$cContractProductComposition = $eDistribution['cContractProductContent']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->isComposed());
		// Sans clone : le brouillon se pose sur les formules de la date, que le panneau parcourt.
		$cContractProductSimple = $eDistribution['cContractProductContent']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->isComposed() === FALSE, clone: FALSE);

		$cDistributionContent = $cContractProductSimple->empty() ? new \Collection() : DistributionContent::model()
			->select([
				'contractProduct', 'content',
				'distribution' => ['status', 'shopDate' => ['deliveryDate']]
			])
			->whereContractProduct('IN', $cContractProductSimple)
			->whereDistribution('!=', $eDistribution)
			->getCollection();

		$eDistributionPrevious = new Distribution();

		foreach($cDistributionContent as $eDistributionContent) {

			$eDistributionContentDate = $eDistributionContent['distribution'];

			if(
				$eDistributionContentDate['status'] === Distribution::ACTIVE and
				$eDistributionContentDate['shopDate']['deliveryDate'] < $deliveryDate and
				($eDistributionPrevious->empty() or $eDistributionContentDate['shopDate']['deliveryDate'] > $eDistributionPrevious['shopDate']['deliveryDate'])
			) {
				$eDistributionPrevious = $eDistributionContentDate;
			}

		}

		$eDistribution['eDistributionPrevious'] = $eDistributionPrevious;

		$cDistributionContentPrevious = new \Collection();

		if($eDistributionPrevious->notEmpty()) {

			foreach($cDistributionContent as $eDistributionContent) {
				if($eDistributionContent['distribution']->is($eDistributionPrevious)) {
					$cDistributionContentPrevious[$eDistributionContent['contractProduct']['id']] = $eDistributionContent;
				}
			}

			DistributionLib::fillWithYear(new \Collection([$eDistributionPrevious['id'] => $eDistributionPrevious]));

		}

		foreach($cContractProductSimple as $contractProductId => $eContractProduct) {

			if($fromPrevious === FALSE and $eDistribution['cDistributionContent']->offsetExists($contractProductId)) {
				$eContractProduct['eDistributionContentDraft'] = $eDistribution['cDistributionContent'][$contractProductId];
			} else if($cDistributionContentPrevious->offsetExists($contractProductId)) {
				$eContractProduct['eDistributionContentDraft'] = $cDistributionContentPrevious[$contractProductId];
			} else {
				$eContractProduct['eDistributionContentDraft'] = new DistributionContent();
			}

		}

		ContractProductLib::fillIngredients($cContractProductComposition->getColumnCollection('product'), $deliveryDate, onlyPublic: FALSE);

	}

	/**
	 * Les contenus postés, un champ `content[<formule>]` par formule de la date, construits sans rien
	 * écrire : la page valide, puis `saveByDistribution()` écrit.
	 *
	 * Une formule absente du POST garde son contenu : l'écran a pu s'ouvrir avant qu'elle soit ajoutée
	 * au contrat. Un champ vide retire la ligne, et il est écarté avant `buildIndex()`, dont la borne
	 * du schéma refuserait la chaîne vide ; la ligne à retirer revient avec un contenu nul.
	 *
	 * Une formule postée qui n'est pas de cette date, et de ce producteur, refuse tout le geste : le
	 * POST est contournable, et écrire les autres champs laisserait croire que tout est enregistré.
	 * Une formule composée aussi, sous son propre refus : son contenu est sa composition, que le
	 * panneau n'écrit pas, et elle a pu passer composée pendant qu'il était ouvert.
	 */
	public static function buildByDistribution(Distribution $eDistribution, array $input): \Collection {

		$eDistribution->expects(['cContractProductContent', 'cDistributionContent']);

		$values = is_array($input['content'] ?? NULL) ? $input['content'] : [];

		if(array_diff(array_keys($values), $eDistribution['cContractProductContent']->getKeys()) !== []) {
			DistributionContent::fail('foreign');
			return new \Collection();
		}

		$cContractProductSimple = $eDistribution['cContractProductContent']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->isComposed() === FALSE);

		if(array_diff(array_keys($values), $cContractProductSimple->getKeys()) !== []) {
			DistributionContent::fail('composition');
			return new \Collection();
		}

		$cDistributionContent = new \Collection();

		foreach($cContractProductSimple as $contractProductId => $eContractProduct) {

			if(array_key_exists($contractProductId, $values) === FALSE) {
				continue;
			}

			$eDistributionContent = $eDistribution['cDistributionContent']->offsetExists($contractProductId) ?
				$eDistribution['cDistributionContent'][$contractProductId] :
				new DistributionContent([
					'distribution' => $eDistribution,
					'contractProduct' => $eContractProduct
				]);

			if($values[$contractProductId] === '') {
				$eDistributionContent['content'] = NULL;
			} else {
				$eDistributionContent->buildIndex(['content'], $input, $contractProductId);
			}

			$cDistributionContent[$contractProductId] = $eDistributionContent;

		}

		return $cDistributionContent;

	}

	/**
	 * Écrit ce que `buildByDistribution()` a construit, dans une seule transaction : le producteur lit
	 * « enregistré » pour tout le panneau, jamais pour une partie.
	 */
	public static function saveByDistribution(\Collection $cDistributionContent): void {

		DistributionContent::model()->beginTransaction();

			foreach($cDistributionContent as $eDistributionContent) {

				if($eDistributionContent['content'] === NULL) {

					if($eDistributionContent->exists()) {
						self::delete($eDistributionContent);
					}

				} else if($eDistributionContent->exists()) {
					self::update($eDistributionContent, ['content']);
				} else {
					self::create($eDistributionContent);
				}

			}

		DistributionContent::model()->commit();

	}

	/**
	 * Le retrait d'une formule emporte ses contenus : ils ne se rattachent à rien d'autre, et une ligne
	 * restée pointerait une formule disparue.
	 */
	public static function deleteByContractProduct(ContractProduct $eContractProduct): void {

		$cDistributionContent = DistributionContent::model()
			->select(['id'])
			->whereContractProduct($eContractProduct)
			->getCollection();

		foreach($cDistributionContent as $eDistributionContent) {
			self::delete($eDistributionContent);
		}

	}

	/**
	 * Sur chaque ligne de la carte de l'adhérent, ce qu'il lit du contenu de sa formule ce jour-là,
	 * rien tant que le jour d'annonce n'est pas venu : le producteur peut l'écrire tôt et le retoucher,
	 * l'adhérent ne lit que ce qui est annoncé.
	 * - `eDistributionContent`, le contenu écrit, vide s'il n'y en a pas ;
	 * - sur le produit, `cItemIngredient`, les lignes de la composition de la date pour une formule
	 *   composée, vides pour une formule simple ou quand le producteur cache la composition. Le texte écrit pour la date ne se lit
	 *   que si aucune composition ne la couvre : une composition cachée le tait aussi ;
	 * - `contentQuantities`, faux quand le producteur cache les quantités de ses compositions à cette
	 *   date (`DistributionHolder::$contentQuantities`) : l'adhérent lit les ingrédients sans elles.
	 *
	 * Une formule se reconnaît à son couple contrat et produit, que la souscription porte.
	 *
	 * Une ligne d'absence ou reportée reste sans contenu : ce panier n'est pas retiré ce jour-là, et
	 * ce que le producteur annonce pour la date ne dit rien de celui qui sera servi ailleurs.
	 */
	public static function fillHome(Distribution $eDistribution): void {

		$eDistribution->expects(['id', 'shopDate' => ['deliveryDate'], 'cSubscriptionDistribution']);

		$cDistributionContent = DistributionContent::model()
			->select([
				'content',
				'contractProduct' => ['product', 'contract']
			])
			->whereDistribution($eDistribution)
			->getCollection();

		$today = \Clock::date();
		$deliveryDate = $eDistribution['shopDate']['deliveryDate'];

		$contents = [];

		foreach($cDistributionContent as $eDistributionContent) {
			$eContractProduct = $eDistributionContent['contractProduct'];
			$contents[$eContractProduct['contract']['id'].'-'.$eContractProduct['product']['id']] = $eDistributionContent;
		}

		$cProductComposition = new \Collection();
		$cSubscriptionDistributionAnnounced = new \Collection();

		foreach($eDistribution['cSubscriptionDistribution'] as $eSubscriptionDistribution) {

			$eSubscription = $eSubscriptionDistribution['subscription'];

			$eSubscriptionDistribution['eDistributionContent'] = new DistributionContent();
			$eSubscription['product']['cItemIngredient'] = new \Collection();
			$eSubscriptionDistribution['contentQuantities'] = TRUE;

			$served = (
				$eSubscriptionDistribution['status'] !== SubscriptionDistribution::ABSENT and
				$eSubscriptionDistribution['postponedTo']->empty()
			);

			// Une commande par date n'a pas de formule : ses produits disent déjà ce qu'elle apporte.
			if($served === FALSE or $eSubscription['contract']['profile'] !== Contract::SEASON_BASKET) {
				continue;
			}

			$days = $eSubscription['contract']['producer']['contentAnnouncedDays'];

			if($days !== NULL and $today < new \DateTimeImmutable($deliveryDate)->modify('-'.$days.' days')->format('Y-m-d')) {
				continue;
			}

			$eSubscriptionDistribution['eDistributionContent'] = $contents[$eSubscription['contract']['id'].'-'.$eSubscription['product']['id']] ?? new DistributionContent();

			if($eSubscription['product']->isComposed()) {
				$cProductComposition[] = $eSubscription['product'];
				$cSubscriptionDistributionAnnounced[] = $eSubscriptionDistribution;
			}

		}

		if($cSubscriptionDistributionAnnounced->empty()) {
			return;
		}

		ContractProductLib::fillIngredients($cProductComposition, $deliveryDate, onlyPublic: FALSE);

		$hiddenQuantities = DistributionHolderLib::getHiddenQuantitiesProducers($eDistribution);

		foreach($cSubscriptionDistributionAnnounced as $eSubscriptionDistribution) {

			$eProduct = $eSubscriptionDistribution['subscription']['product'];

			$eSubscriptionDistribution['contentQuantities'] = in_array($eSubscriptionDistribution['subscription']['contract']['producer']['id'], $hiddenQuantities, TRUE) === FALSE;

			if($eProduct['cItemIngredient']->notEmpty()) {

				$eSubscriptionDistribution['eDistributionContent'] = new DistributionContent();

				if($eProduct['compositionVisibility'] !== \product\Product::PUBLIC) {
					$eProduct['cItemIngredient'] = new \Collection();
				}

			}

		}

	}

	/**
	 * Dans le bloc de chaque producteur de la feuille, le contenu de chaque formule de ses paniers de
	 * saison qui couvre la date (`cContractProductContent`), rangées comme le panneau du producteur
	 * (`compareByContract()`) : le collectif sait ce que chaque panier doit contenir au moment de les
	 * remettre. Aucun délai d'annonce ici, la feuille servant le jour même.
	 *
	 * Chaque formule porte le contenu écrit (`eDistributionContent`, vide s'il n'y en a pas), et le
	 * produit d'une formule composée sa composition de la date (`cItemIngredient`), même cachée aux
	 * adhérents : le collectif remet le panier. Seules restent les formules qui ont une ligne à lire,
	 * une formule simple dont le contenu est écrit et toute formule composée, que sa composition
	 * manquante fait lire « à annoncer ».
	 *
	 * `sharedProduct` dit qu'un autre contrat du même producteur livre le même produit ce jour : les
	 * deux lignes porteraient le même nom, et la feuille nomme alors le contrat de chacune.
	 */
	public static function fillSheet(Distribution $eDistribution, \Collection $cProducer): void {

		$deliveryDate = $eDistribution['shopDate']['deliveryDate'];

		// Un contrat archivé a pu livrer cette date : sa feuille se relit après coup.
		$cContractProduct = self::findByDate(self::getSeasonBaskets($cProducer, [Contract::OPEN, Contract::ARCHIVED]), $deliveryDate);

		$cDistributionContent = $cContractProduct->empty() ? new \Collection() : DistributionContent::model()
			->select(['contractProduct', 'content'])
			->whereDistribution($eDistribution)
			->whereContractProduct('IN', $cContractProduct)
			->getCollection(NULL, NULL, 'contractProduct');

		$cContractProduct = $cContractProduct->find(fn(ContractProduct $eContractProduct) => (
			$eContractProduct['product']->isComposed() or
			$cDistributionContent->offsetExists($eContractProduct['id'])
		));

		ContractProductLib::fillIngredients($cContractProduct->getColumnCollection('product'), $deliveryDate, onlyPublic: FALSE);

		$products = array_count_values($cContractProduct->makeArray(fn(ContractProduct $eContractProduct) => self::getSheetProductKey($eContractProduct)));

		foreach($cContractProduct as $eContractProduct) {
			$eContractProduct['eDistributionContent'] = $cDistributionContent[$eContractProduct['id']] ?? new DistributionContent();
			$eContractProduct['sharedProduct'] = ($products[self::getSheetProductKey($eContractProduct)] > 1);
		}

		foreach($cProducer as $eProducer) {
			$eProducer['cContractProductContent'] = $cContractProduct->find(fn(ContractProduct $eContractProduct) => $eContractProduct['contract']['producer']->is($eProducer));
		}

	}

	/**
	 * Les formules des paniers de saison de ces producteurs, dans ces états de contrat, indexées par
	 * identifiant et rangées comme leur contrat (`compareByContract()`).
	 */
	private static function getSeasonBaskets(\Collection $cProducer, array $statuses): \Collection {

		if($cProducer->empty()) {
			return new \Collection();
		}

		return ContractProduct::model()
			->select([
				'id',
				'product' => ['name', 'profile'],
				'contract' => ['name', 'producer', 'startAt', 'endAt']
			])
			->join(Contract::model(), 'm1.contract = m2.id')
			->where('m2.producer', 'IN', $cProducer)
			->where('m2.profile', Contract::SEASON_BASKET)
			->where('m2.status', 'IN', $statuses)
			->getCollection(NULL, NULL, 'id')
			->sort(fn(ContractProduct $eContractProduct1, ContractProduct $eContractProduct2) => self::compareByContract($eContractProduct1, $eContractProduct2));

	}

	/**
	 * Parmi ces formules, celles dont le contrat couvre la date, avec leur index.
	 */
	private static function findByDate(\Collection $cContractProduct, string $date): \Collection {

		return $cContractProduct->find(fn(ContractProduct $eContractProduct) => (
			$eContractProduct['contract']['startAt'] <= $date and
			$date <= $eContractProduct['contract']['endAt']
		));

	}

	/**
	 * Les formules d'un contrat dans l'ordre où le contrat les liste, celui de leur ajout
	 * (`ContractProductLib::fillContracts()`), et non par nom : « Grand panier » passerait devant
	 * « Petit panier ». Plusieurs contrats se suivent par nom, chacun gardant ses formules ensemble.
	 *
	 * Une closure et non un tableau de propriétés : un tableau ne suit qu'une branche par clé de tête,
	 * et le nom comme l'identifiant du contrat sont sous la même clé, `contract`.
	 */
	private static function compareByContract(ContractProduct $eContractProduct1, ContractProduct $eContractProduct2): int {

		return (
			\L::getCollator(TRUE)->compare($eContractProduct1['contract']['name'], $eContractProduct2['contract']['name']) ?:
			$eContractProduct1['contract']['id'] <=> $eContractProduct2['contract']['id'] ?:
			$eContractProduct1['id'] <=> $eContractProduct2['id']
		);

	}

	private static function getSheetProductKey(ContractProduct $eContractProduct): string {
		return $eContractProduct['contract']['producer']['id'].'-'.$eContractProduct['product']['id'];
	}

}
?>
