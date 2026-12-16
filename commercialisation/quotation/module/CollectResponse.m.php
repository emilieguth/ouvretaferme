<?php
namespace quotation;

abstract class CollectResponseElement extends \Element {

	use \FilterElement;

	private static ?CollectResponseModel $model = NULL;

	public static function getSelection(): array {
		return CollectResponse::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CollectResponseModel {
		if(self::$model === NULL) {
			self::$model = new CollectResponseModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CollectResponse::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CollectResponseModel extends \ModuleModel {

	protected string $module = 'quotation\CollectResponse';
	protected string $package = 'quotation';
	protected string $table = 'quotationCollectResponse';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'collect' => ['element32', 'quotation\Collect', 'cast' => 'element'],
			'response' => ['element32', 'quotation\Response', 'cast' => 'element'],
			'answeredAt' => ['datetime', 'cast' => 'string'],
			'excluded' => ['bool', 'cast' => 'bool'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'collect', 'response', 'answeredAt', 'excluded', 'createdAt'
		]);

		$this->propertiesToModule += [
			'collect' => 'quotation\Collect',
			'response' => 'quotation\Response',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['response']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['collect', 'response']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'excluded' :
				return FALSE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): CollectResponseModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CollectResponseModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CollectResponseModel {
		return $this->where('id', ...$data);
	}

	public function whereCollect(...$data): CollectResponseModel {
		return $this->where('collect', ...$data);
	}

	public function whereResponse(...$data): CollectResponseModel {
		return $this->where('response', ...$data);
	}

	public function whereAnsweredAt(...$data): CollectResponseModel {
		return $this->where('answeredAt', ...$data);
	}

	public function whereExcluded(...$data): CollectResponseModel {
		return $this->where('excluded', ...$data);
	}

	public function whereCreatedAt(...$data): CollectResponseModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class CollectResponseCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CollectResponse {

		$e = new CollectResponse();

		if(empty($id)) {
			CollectResponse::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CollectResponse::getSelection();
		}

		if(CollectResponse::model()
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
			$properties = CollectResponse::getSelection();
		}

		if($sort !== NULL) {
			CollectResponse::model()->sort($sort);
		}

		return CollectResponse::model()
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

	public static function getNewElement(array $properties = []): CollectResponse {

		return new CollectResponse($properties);

	}

	public static function create(CollectResponse $e): void {

		CollectResponse::model()->insert($e);

	}

	public static function update(CollectResponse $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CollectResponse::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CollectResponse $e, array $properties): void {

		self::$affected = CollectResponse::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CollectResponse $e): void {

		$e->expects(['id']);

		self::$affected = CollectResponse::model()->delete($e);

	}

}


class CollectResponsePage extends \ModulePage {

	protected string $module = 'quotation\CollectResponse';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CollectResponseLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CollectResponseLib::getPropertiesUpdate()
		);
	}

}
?>