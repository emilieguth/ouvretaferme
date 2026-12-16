<?php
namespace financialYear;

abstract class ReviewElement extends \Element {

	use \FilterElement;

	private static ?ReviewModel $model = NULL;

	public static function getSelection(): array {
		return Review::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ReviewModel {
		if(self::$model === NULL) {
			self::$model = new ReviewModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Review::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ReviewModel extends \ModuleModel {

	protected string $module = 'financialYear\Review';
	protected string $package = 'financialYear';
	protected string $table = 'financialYearReview';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'questionKey' => ['text8', 'cast' => 'string'],
			'verified' => ['bool', 'cast' => 'bool'],
			'comment' => ['text16', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'cast' => 'string'],
			'updatedBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'financialYear', 'questionKey', 'verified', 'comment', 'createdAt', 'updatedAt', 'updatedBy'
		]);

		$this->propertiesToModule += [
			'financialYear' => 'financialYear\FinancialYear',
			'updatedBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['financialYear', 'questionKey']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'updatedAt' :
				return new \Sql('NOW()');

			case 'updatedBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): ReviewModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ReviewModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ReviewModel {
		return $this->where('id', ...$data);
	}

	public function whereFinancialYear(...$data): ReviewModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereQuestionKey(...$data): ReviewModel {
		return $this->where('questionKey', ...$data);
	}

	public function whereVerified(...$data): ReviewModel {
		return $this->where('verified', ...$data);
	}

	public function whereComment(...$data): ReviewModel {
		return $this->where('comment', ...$data);
	}

	public function whereCreatedAt(...$data): ReviewModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): ReviewModel {
		return $this->where('updatedAt', ...$data);
	}

	public function whereUpdatedBy(...$data): ReviewModel {
		return $this->where('updatedBy', ...$data);
	}


}


abstract class ReviewCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Review {

		$e = new Review();

		if(empty($id)) {
			Review::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Review::getSelection();
		}

		if(Review::model()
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
			$properties = Review::getSelection();
		}

		if($sort !== NULL) {
			Review::model()->sort($sort);
		}

		return Review::model()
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

	public static function getNewElement(array $properties = []): Review {

		return new Review($properties);

	}

	public static function create(Review $e): void {

		Review::model()->insert($e);

	}

	public static function update(Review $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Review::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Review $e, array $properties): void {

		self::$affected = Review::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Review $e): void {

		$e->expects(['id']);

		self::$affected = Review::model()->delete($e);

	}

}


class ReviewPage extends \ModulePage {

	protected string $module = 'financialYear\Review';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ReviewLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ReviewLib::getPropertiesUpdate()
		);
	}

}
?>