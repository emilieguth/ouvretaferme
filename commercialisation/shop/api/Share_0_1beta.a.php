<?php
namespace shop;

/**
 * Les participations à une boutique collective : une ligne par producteur qui y vend. L'animateur
 * n'y figure pas, sa boutique lui appartenant déjà, et c'est ce qui distingue les deux rôles partout
 * ailleurs, et notamment dans shopList.
 *
 * Deux structures lisent une participation, et n'en font pas la même chose. L'animateur voit toutes
 * celles de sa boutique et fixe le libellé sous lequel chaque producteur apparaît sur l'étal. Le
 * producteur ne voit que la sienne et choisit le moyen de paiement qui lui revient. C'est la
 * répartition de ShareLib::getPropertiesUpdate(), reprise ici sans pouvoir s'y appuyer.
 *
 * Rejoindre une boutique et la quitter ne sont pas exposés : l'entrée se fait par une invitation que
 * la propriétaire adresse à un producteur (structure\Invite de type PRODUCER), et la sortie emporte
 * les catalogues rattachés. Ni l'une ni l'autre ne se ramène à un POST ou à un DELETE sur cette ligne.
 */
class Share_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'shops';

	public function __construct() {

		$this->read('shopShare/{id}');
		$this->update('shopShare/{id}');

		$this->element(
			'shop\Share',
			// Le moyen de paiement ne regarde que le producteur : l'écran de l'animateur ne le montre pas
			// (ShareUi::update()). La question porte sur la participation et non sur $data->e, qui est la
			// boutique sur shop/{id}/sharesList.
			fn(\ApiData $data, Share $e) => [
				'id', 'shop', 'structure', 'structureName', 'label',
				...($e['structure']['id'] === $data->eStructure['id'] ? ['paymentMethod'] : []),
				'position'
			],
			[
				// Le nom que la boutique affiche à ses clients : l'animateur, qui ne lit pas la fiche de
				// ses producteurs, n'aurait sinon que leur identifiant.
				'structureName' => fn(\ApiData $data, Share $e) => $e['structure']['name'],
			]
		);

	}

	/**
	 * ShareLib::getPropertiesUpdate() départage l'animateur du producteur par Share::isSelf(), qui pèse
	 * les droits du membre connecté sur la structure. L'API n'a pas de membre : son jeton porte une
	 * structure, et c'est elle qui dit de quel côté on est. La règle est la même, la question posée est
	 * la seule que l'API sache poser.
	 */
	public function getPropertiesUpdate(\ApiData $data): array {

		return ShareLib::getPropertiesUpdateBySelf($data->e['structure']['id'] === $data->eStructure['id']);

	}

	/**
	 * Le moyen de paiement est vérifié contre ceux que la structure du participant propose sur une
	 * boutique (Share::build()) : la structure doit être chargée, et pas seulement référencée.
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'structure' => \structure\StructureElement::getSelection(),
			'shop' => Shop::getSelection()
		];

	}

	/**
	 * Les participations aux boutiques que la structure du jeton anime, et la sienne dans les boutiques
	 * où elle vend. Share::canRead() n'ouvre que le premier cas, mais son canWrite() ouvre le second :
	 * un producteur qui peut changer son moyen de paiement peut le lire.
	 */
	public function getNewModel(\ApiData $data): ShareModel {

		$cShopOwned = new ShopModel()
			->whereStructure($data->eStructure)
			->whereStatus('!=', Shop::DELETED)
			->getColumn('id');

		return new ShareModel()
			->or(
				fn() => $this->whereStructure($data->eStructure),
				fn() => $this->whereShop('IN', $cShopOwned)
			);

	}

	public function getNewElement(\ApiData $data): Share {

		return new Share([
			'shop' => new Shop(),
			'structure' => new \structure\Structure(),
			'paymentMethod' => new \payment\Method()
		]);

	}

}
?>
