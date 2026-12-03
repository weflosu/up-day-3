<?php

interface Renderable {
    public function render($id);   // вернуть HTML-код карточки
}

abstract class MediaItem {
    public $id;
    public $title;
    public $year;
    public $isBorrowed = false;

    public function __construct($id, $title, $year) {
        $this->id = $id;
        $this->title = $title;
        $this->year  = (int)$year;
    }

    // каждый потомок обязан назвать свой тип ("Книга", "Журнал"...)
    abstract public function getType();

    // общая логика поиска: ищем подстроку в названии (без учёта регистра)
    public function matches($query) {
        return $query === ""
            || mb_stripos($this->title, $query) !== false;
    }

    // возраст издания — общий метод для всех потомков
    public function getAge() {
        return (int)date("Y") - $this->year;
    }

    public function toggleBorrow()
    {
        $this->isBorrowed = !$this->isBorrowed;
    }
}



class Book extends MediaItem implements Renderable{
    public $author;

    public function __construct($id, $title, $year, $author) {
        parent::__construct($id, $title, $year);
        $this->author = $author;
    }

    public function getType() { return "Книга"; }

    public function matches($query) {
        // книга ищется ещё и по автору
        return parent::matches($query)
            || mb_stripos($this->author, $query) !== false;
    }

    public function render($index) {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $borrowedClass = $this->isBorrowed ? "borrowed" : "";
        $borrowedText = $this->isBorrowed ? "<b>(на руках)</b>" : "";

        return "<div class='card-item {$borrowedClass}'>
            <b>📕 $t</b>{$borrowedText}<br>
            {$this->getType()} • $a • {$this->year} г.<br>
            <small>Возраст: {$this->getAge()} лет</small><br>
            <a href='?borrow={$this->id}'>" . ($this->isBorrowed ? "Вернуть" : "Выдать") . "</a>
        </div>";
    }
}

class Magazine extends MediaItem implements Renderable {
    public $number;

    public function __construct($id, $title, $year, $number) {
        parent::__construct($id, $title, $year);
        $this->number = (int)$number;
    }

    public function getType() { return "Журнал"; }

    public function render($index) {
        $t = htmlspecialchars($this->title);
        $borrowedClass = $this->isBorrowed ? "borrowed" : "";
        $borrowedText = $this->isBorrowed ? "<b>(на руках)</b>" : "";

        return "<div class='card-item {$borrowedClass}'>
            <b>📰 $t</b>{$borrowedText}<br>
            {$this->getType()} • №{$this->number} • {$this->year} г.<br>
            <a href='?borrow={$this->id}'>" . ($this->isBorrowed ? "Вернуть" : "Выдать") . "</a>
        </div>";
    }
}


class Dvd extends MediaItem implements Renderable {
    public $duration;

    public function __construct($id, $title, $year, $duration) {
        parent::__construct($id, $title, $year);
        $this->duration = (int)$duration;
    }

    public function getType() { return "DVD"; }

    public function render($index) {
        $t = htmlspecialchars($this->title);
        $borrowedClass = $this->isBorrowed ? "borrowed" : "";
        $borrowedText = $this->isBorrowed ? "<b>(на руках)</b>" : "";

        return "<div class='card-item {$borrowedClass}'>
            <b>🎬 $t</b>{$borrowedText}<br>
            {$this->getType()} • {$this->duration} мин. • {$this->year} г.<br>
            <a href='?borrow={$this->id}'>" . ($this->isBorrowed ? "Вернуть" : "Выдать") . "</a>
        </div>";
    }
}







class Library {
    private $items = [];
    private $file = "library.json";
    private $nextId = 1;

    public function add(MediaItem $item) {
        $this->items[] = $item;
    }

    // поиск: возвращает только подходящие издания
    public function search($query) {
        $result = [];
        foreach ($this->items as $item) {
            if ($item->matches(trim($query))) $result[] = $item;
        }
        return $result;
    }

    public function getById($id)
    {
        foreach ($this->items as $item) {
            if ($item->id == $id) return $item;
        }
        return null;
    }


    public function count() {
        return count($this->items);
    }

    public function getNextId() {
        $id = $this->nextId;
        $this->nextId++;
        return $id;
    }

    public function stats() {
        $stats = ["books" => 0, "magazines" => 0, "dvds" => 0];
        foreach ($this->items as $item) {
            if ($item instanceof Book) $stats["books"]++;
            elseif ($item instanceof Magazine) $stats["magazines"]++;
            elseif ($item instanceof Dvd) $stats["dvds"]++;
        }
        return $stats;
    }

    public function sortByYear(&$items) {
        usort($items, function($a, $b) {
            return $a->year <=> $b->year;
        });
    }

    public function save() {
        $data = [];
        foreach ($this->items as $item) {
            $arr = [
                "type" => strtolower(get_class($item)),
                "id" => $item->id,
                "title" => $item->title,
                "year" => $item->year,
                "isBorrowed" => $item->isBorrowed
            ];
            if ($item instanceof Book) $arr["author"] = $item->author;
            elseif ($item instanceof Magazine) $arr["number"] = $item->number;
            elseif ($item instanceof Dvd) $arr["duration"] = $item->duration;

            $data[] = $arr;
        }
        file_put_contents($this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $currentId = $a["id"] ?? $this->nextId;
            $this->nextId = max($this->nextId, $currentId + 1);

            $obj = null;

            if (isset($a["type"])) {
                if ($a["type"] === "book") {
                    $obj = new Book($currentId, $a["title"], $a["year"], $a["author"] ?? "");
                } elseif ($a["type"] === "magazine") {
                    $obj = new Magazine($currentId, $a["title"], $a["year"], $a["number"] ?? 0);
                } elseif ($a["type"] === "dvd") {
                    $obj = new Dvd($currentId, $a["title"], $a["year"], $a["duration"] ?? 0);
                }
            }

            if ($obj !== null) {
                $obj->isBorrowed = $a["isBorrowed"] ?? false;
                $this->items[] = $obj;
            }
        }
    }
}

$lib = new Library();
$lib->load();

if (isset($_GET["borrow"])) {
    $item = $lib->getById((int)$_GET["borrow"]);
    if ($item) {
        $item->toggleBorrow();
        $lib->save();
    }
    header("Location: index.php");
    exit;
}

// добавление издания
if (isset($_POST["title"], $_POST["year"], $_POST["kind"])) {
    $title = trim($_POST["title"]);
    $year = (int)$_POST["year"];
    $id = $lib->getNextId();

    if ($title !== "" && $year > 1400 && $year <= (int)date("Y")) {
        if ($_POST["kind"] === "book") {
            $lib->add(new Book($id, $title, $year, trim($_POST["author"] ?? "")));
        } elseif ($_POST["kind"] === "magazine") {
            $lib->add(new Magazine($id, $title, $year, (int)($_POST["number"] ?? 0)));
        } elseif ($_POST["kind"] === "dvd") {
            $lib->add(new Dvd($id, $title, $year, (int)($_POST["duration"] ?? 0)));
        }
        $lib->save();
        header("Location: index.php");
        exit;
    }
}

// поисковый запрос (может быть пустым — тогда показываем всё)
$query = $_GET["q"] ?? "";
$found = $lib->search($query);

if (isset($_GET["sort"]) && $_GET["sort"] === "year") {
    $lib->sortByYear($found);
}

$stats = $lib->stats();
?>


<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8"><title>Библиотека</title>
    <style>
        body { font-family: sans-serif; max-width: 700px; margin: 30px auto; }
        .card-item { border: 1px solid #ccc; border-radius: 8px;
            padding: 10px 14px; margin: 8px 0; }
        form { margin: 14px 0; padding: 12px; background: #eef2fb; border-radius: 8px; }
        .stats-box {
            background: #e8f5e9;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-weight: bold;
        }
        a {
            color: #047857;
            text-decoration: none;
            margin-right: 10px;
        }
    </style>
</head>
<body>
<h1>Электронная библиотека</h1>

<div class="stats-box">
    Всего: <?= $lib->count() ?> |
    Книг: <?= $stats["books"] ?> |
    Журналов: <?= $stats["magazines"] ?> |
    DVD: <?= $stats["dvds"] ?> |
    <a href="?sort=year">Сортировать по году</a>
</div>


<form method="get">
    <input type="text" name="q" placeholder="Поиск по названию или автору..."
           value="<?= htmlspecialchars($query) ?>">
    <button>Найти</button>
</form>

<form method="post">
    <b>Добавить:</b><br>
    <select name="kind" id="kindSelect">
        <option value="book">Книга</option>
        <option value="magazine">Журнал</option>
        <option value="dvd">DVD</option>
    </select>
    <input type="text" name="title" placeholder="Название" required>
    <input type="number" name="year" placeholder="Год" required>

    <input type="text" name="author" placeholder="Автор (для книги)">
    <input type="number" name="number" placeholder="Номер (для журнала)">
    <input type="number" name="duration" placeholder="Длительность (мин)">
    <button>Добавить</button>
</form>

<p>Найдено изданий: <b><?= count($found) ?></b>
    (всего в библиотеке: <?= $lib->count() ?>)</p>

<?php foreach ($found as $item): ?>
    <?= $item->render($item->id) ?>
<?php endforeach; ?>
</body></html>
