<?php
namespace quotation;

abstract class ProductElement extends \Element {

	use \FilterElement;

	private static ?ProductModel $model = NULL;

	const ACCEPTED = 'accepted';
	const SUGGESTED = 'suggested';
	const REFUSED = 'refused';

	public static function getSelection(): array {
		return Product::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProductModel {
		if(self::$model === NULL) {
			self::$model = new ProductModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Product::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProductModel extends \ModuleModel {

	protected string $module = 'quotation\Product';
	protected string $package = 'quotation';
	protected string $table = 'quotationProduct';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'product' => ['element32', 'product\Product', 'cast' => 'element'],
			'quotation' => ['element32', 'quotation\Quotation', 'cast' => 'element'],
			'status' => ['enum', [\quotation\Product::ACCEPTED, \quotation\Product::SUGGESTED, \quotation\Product::REFUSED], 'cast' => 'enum'],
			'catalogPricePrivate' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.01, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'catalogPricePro' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.01, 'max' => 99999999.99, 'null' => TRUE, 'cast' => 'float'],
			'catalogPriceAt' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'product', 'quotation', 'status', 'catalogPricePrivate', 'catalogPricePro', 'catalogPriceAt', 'createdAt', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'product' => 'product\Product',
			'quotation' => 'quotation\Quotation',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['structure'],
			['quotation']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['product', 'quotation']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Product::ACCEPTED;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ProductModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProductModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProductModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): ProductModel {
		return $this->where('structure', ...$data);
	}

	public function whereProduct(...$data): ProductModel {
		return $this->where('product', ...$data);
	}

	public function whereQuotation(...$data): ProductModel {
		return $this->where('quotation', ...$data);
	}

	public function whereStatus(...$data): ProductModel {
		return $this->where('status', ...$data);
	}

	public function whereCatalogPricePrivate(...$data): ProductModel {
		return $this->where('catalogPricePrivate', ...$data);
	}

	public function whereCatalogPricePro(...$data): ProductModel {
		return $this->where('catalogPricePro', ...$data);
	}

	public function whereCatalogPriceAt(...$data): ProductModel {
		return $this->where('catalogPriceAt', ...$data);
	}

	public function whereCreatedAt(...$data): ProductModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): ProductModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class ProductCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Product {

		$e = new Product();

		if(empty($id)) {
			Product::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Product::getSelection();
		}

		if(Product::model()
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
			$properties = Product::getSelection();
		}

		if($sort !== NULL) {
			Product::model()->sort($sort);
		}

		return Product::model()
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

	public static function getNewElement(array $properties = []): Product {

		return new Product($properties);

	}

	public static function create(Product $e): void {

		Product::model()->insert($e);

	}

	public static function update(Product $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Product::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Product $e, array $properties): void {

		self::$affected = Product::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Product $e): void {

		$e->expects(['id']);

		self::$affected = Product::model()->delete($e);

	}

}


class ProductPage extends \ModulePage {

	protected string $module = 'quotation\Product';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProductLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProductLib::getPropertiesUpdate()
		);
	}

}
?>