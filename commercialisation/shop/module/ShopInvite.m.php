<?php
namespace shop;

abstract class ShopInviteElement extends \Element {

	use \FilterElement;

	private static ?ShopInviteModel $model = NULL;

	public static function getSelection(): array {
		return ShopInvite::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ShopInviteModel {
		if(self::$model === NULL) {
			self::$model = new ShopInviteModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ShopInvite::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ShopInviteModel extends \ModuleModel {

	protected string $module = 'shop\ShopInvite';
	protected string $package = 'shop';
	protected string $table = 'shopShopInvite';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'invite' => ['element32', 'structure\Invite', 'unique' => TRUE, 'cast' => 'element'],
			'shop' => ['element32', 'shop\Shop', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'invite', 'shop'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'invite' => 'structure\Invite',
			'shop' => 'shop\Shop',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['shop']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['invite']
		]);

	}

	public function select(...$fields): ShopInviteModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ShopInviteModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ShopInviteModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): ShopInviteModel {
		return $this->where('structure', ...$data);
	}

	public function whereInvite(...$data): ShopInviteModel {
		return $this->where('invite', ...$data);
	}

	public function whereShop(...$data): ShopInviteModel {
		return $this->where('shop', ...$data);
	}


}


abstract class ShopInviteCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ShopInvite {

		$e = new ShopInvite();

		if(empty($id)) {
			ShopInvite::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ShopInvite::getSelection();
		}

		if(ShopInvite::model()
			->select($properties)
			->whereId($id)
			->get($e) === FALSE) {
				$e->setGhost($id);
		}

		return $e;

	}

	public static function getByIds(mixed $ids, array $properties = [], mixed $sort = NULL, mixed $index = NULL): \Collection {

		if(empty($ids)) {
			return new \Collection();
		}

		if($properties === []) {
			$properties = ShopInvite::getSelection();
		}

		if($sort !== NULL) {
			ShopInvite::model()->sort($sort);
		}

		return ShopInvite::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getCache(mixed $key, \Closure $callback): mixed {
		self::$cache[$key] ??= $callback();
		return self::$cache[$key];
	}

	public static function getAffected(): ?int {
		return self::$affected;
	}

	public static function getNewElement(array $properties = []): ShopInvite {

		return new ShopInvite($properties);

	}

	public static function create(ShopInvite $e): void {

		ShopInvite::model()->insert($e);

	}

	public static function update(ShopInvite $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ShopInvite::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ShopInvite $e, array $properties): void {

		self::$affected = ShopInvite::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ShopInvite $e): void {

		$e->expects(['id']);

		self::$affected = ShopInvite::model()->delete($e);

	}

}


class ShopInvitePage extends \ModulePage {

	protected string $module = 'shop\ShopInvite';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ShopInviteLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ShopInviteLib::getPropertiesUpdate()
		);
	}

}
?>