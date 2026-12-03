<?php
class Task {
    public $id;
    public $title;
    public $done = false;
    public $priority = "normal";
    public $createdAt;

    public function __construct($id, $title, $priority) {
        $this->id = $id;
        $this->title = $title;
        $this->priority = $priority;
        $this->createdAt = date("d.m.Y H:i");
    }

    // переключить статус "выполнено / не выполнено"
    public function toggle() {
        $this->done = !$this->done;
    }

    // превратить объект в массив (понадобится для сохранения в файл)
    public function toArray() {
        return [
            "id"    => $this->id,
            "title" => $this->title,
            "done"  => $this->done,
            "priority"  => $this->priority,
            "createdAt"  => $this->createdAt,
        ];
    }

    // восстановить объект из массива (статический метод-фабрика)
    public static function fromArray($a) {
        $task = new Task($a["id"], $a["title"], $a["priority"] ?? "normal");
        $task->done = $a["done"];
        $task->createdAt = $a["createdAt"] ?? date("d.m.Y H:i");
        return $task;
    }
}

class TaskList {
    private $tasks = [];              // массив объектов Task
    private $file = "tasks.json";     // файл-хранилище

    public function add(Task $t) {
        $this->tasks[] = $t;
    }

    public function all() {
        return $this->tasks;
    }

    // id для новой задачи: максимальный существующий + 1
    public function nextId() {
        $max = 0;
        foreach ($this->tasks as $t) {
            if ($t->id > $max) $max = $t->id;
        }
        return $max + 1;
    }

    public function find($id) {
        foreach ($this->tasks as $t) {
            if ($t->id === $id) return $t;
        }
        return null;
    }

    public function remove($id) {
        $this->tasks = array_values(array_filter(
            $this->tasks,
            fn($t) => $t->id !== $id
        ));
    }

    public function save() {
        $data = [];
        foreach ($this->tasks as $t) {
            $data[] = $t->toArray();
        }
        file_put_contents(
            $this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $this->tasks[] = Task::fromArray($a);
        }
    }

    public function countDone()
    {
        $count = 0;
        foreach ($this->tasks as $t) {
            if ($t->done) $count ++;
        }
        return $count;
    }

    public function getFilteredAndSorted($mode) {
        $filtered = array_filter($this->tasks, function($t) use ($mode) {
            if ($mode === 'active') return !$t->done;
            if ($mode === 'done') return $t->done;
            return true;
        });
        $filtered = array_values($filtered);

        usort($filtered, function($a, $b) {
            if ($a->done !== $b->done) {
                return $a->done ? 1 : -1;
            }
            return $a->priority <=> $b->priority;
        });

        return $filtered;
    }
}

$list = new TaskList();
$list->load();

$filter = $_GET['filter'] ?? 'all';

// 1. Добавление задачи (форма отправлена методом POST)
if (isset($_POST["title"]) && trim($_POST["title"]) !== "") {
    $priority = $_POST["priority"] ?? "normal";
    $list->add(new Task($list->nextId(), trim($_POST["title"]), $priority));
    $list->save();
    header("Location: index.php?filter=" . urlencode($filter));   // перезагрузка, чтобы форма не отправилась повторно
    exit;
}

// 2. Переключение статуса (ссылка ?toggle=ID)
if (isset($_GET["toggle"])) {
    $task = $list->find((int)$_GET["toggle"]);
    if ($task) {
        $task->toggle();
        $list->save();
    }
    header("Location: index.php?filter=" . urlencode($filter));
    exit;
}

// 3. Удаление (ссылка ?delete=ID)
if (isset($_GET["delete"])) {
    $list->remove((int)$_GET["delete"]);
    $list->save();
    header("Location: index.php?filter=" . urlencode($filter));
    exit;
}

$displayTasks = $list->getFilteredAndSorted($filter);
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мой список задач</title>
    <style>
        body { font-family: sans-serif; max-width: 600px; margin: 30px auto; }
        .done { text-decoration: line-through; color: gray; }
        li { margin: 6px 0; }
        a { color: #047857; text-decoration: none; margin-left: 8px; }
        .date {
            font-size: 0.8em;
            color: #888;
            display: block;
            margin-top: 2px;
        }
        .stats {
            background: #f0f0f0;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 15px;
        }
        .filters {
            margin-bottom: 15px;
        }
        .filters a {
            margin-right: 10px;
            font-weight: bold;
        }
        .filters a.active {
            color: #000;
            text-decoration: underline;
        }
    </style>
</head>
<body>
<h1>Мой список задач</h1>

<div class="stats">
    Всего задач: <?= count($list->all()) ?>,
    Выполнено: <?= $list->countDone() ?>,
    Осталось: <?= count($list->all()) - $list->countDone() ?>
</div>

<div class="filters">
    <a href="?filter=all" class="<?= $filter === 'all' ? 'active' : '' ?>">Все</a>
    <a href="?filter=active" class="<?= $filter === 'active' ? 'active' : ''?>">Активные</a>
    <a href="?filter=done" class="<?= $filter === 'done' ? 'active' : ''?>">Выполненные</a>
</div>

<form method="post">
    <input type="text" name="title" placeholder="Новая задача..." required style="width: 60%;">
    <select name="priority" style="padding: 5px;">
        <option value="normal">Обычная</option>
        <option value="important">🔥 Важная</option>
    </select>
    <button type="submit">Добавить</button>
</form>

<ul>
    <?php foreach ($displayTasks as $t): ?>
        <li class="<?= $t->done ? "done" : "" ?>">
            <?= ($t->priority === 'important' ? '🔥 ' : '') ?>
            <?= htmlspecialchars($t->title) ?>

            <span class="date">Создано: <?= htmlspecialchars($t->createdAt) ?></span>
            <a href="?toggle=<?= $t->id ?>&filter=<?= urlencode($filter) ?>">✓</a>
            <a href="?delete=<?= $t->id ?>&filter=<?= urlencode($filter) ?>">✖</a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if (count($displayTasks) === 0): ?>
    <p>В этой категории задач нет</p>
<?php endif; ?>
</body>
</html>
