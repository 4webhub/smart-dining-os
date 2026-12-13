<?php
/**
 * 1. FIREWALL FIRST
 * We load phpshield immediately to block attackers before
 * we even start a session or load the site.
 */
require_once __DIR__ . '/phpshield/phpshield.php';

/**
 * 2. SECURITY LOGGING
 * Log the visitor information.
 */
function logVisitorIP() {
    $logFile = 'clientsIPs.log';

    $ip = $_SERVER['REMOTE_ADDR'];
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim($ips[0]);
    }

    $timestamp = date("Y-m-d H:i:s");
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $page = $_SERVER['REQUEST_URI'];

    $logEntry = "[$timestamp] IP: $ip - Page: $page - UA: $userAgent" . PHP_EOL;
    file_put_contents($logFile, $logEntry, FILE_APPEND);
}

logVisitorIP();

/**
 * 3. SESSION & LANGUAGE SYSTEM
 */
session_start();
require_once __DIR__ . '/superadm/config_admin.php';

$allowed_languages = ['en', 'pt', 'de', 'es', 'ua'];
$lang = $_GET['lang'] ?? $_SESSION['lang'] ?? 'en';

if (!in_array($lang, $allowed_languages, true)) {
    $lang = 'en';
}
$_SESSION['lang'] = $lang;

$current_script = basename($_SERVER['PHP_SELF'], ".php");
$url_slug = ($current_script === 'index') ? '' : '-' . $current_script;

$languages = [
    'en' => '&#127468;&#127468; EN',
    'pt' => '&#127477;&#127481; PT',
    'de' => '&#127465;&#127466; DE',
    'es' => '&#127466;&#127480; ES',
    'ua' => '&#127482;&#127462; UA'
];

// Fetch restaurant info & categories with multi-language support
$stmt2 = $pdo->query("SELECT * FROM admin_settings LIMIT 1");
$adminInfo = $stmt2->fetch(PDO::FETCH_ASSOC) ?: [];

$categoriesList = [];
$catQuery = $pdo->prepare("
    SELECT
        c.id,
        COALESCE(ct.name, c.name) AS name,
        COALESCE(ct.description, c.description, '') AS `description`,
        COALESCE(ct.tooltip, c.tooltip, '') AS tooltip,
        COALESCE(c.image, 'images/icons/default.jpg') AS image
    FROM categories c
    LEFT JOIN category_translations ct ON c.id = ct.category_id AND ct.language = ?
    ORDER BY COALESCE(ct.name, c.name) ASC
");
$catQuery->execute([$lang]);

while ($cat = $catQuery->fetch(PDO::FETCH_ASSOC)) {
    $cId = $cat['id'];
    $categoriesList[] = [
        'id'          => $cId,
        'name'        => $cat['name'],
        'description' => $cat['description'],
        'tooltip'     => $cat['tooltip'],
        'image'       => $cat['image'],
        'anchor'      => 'cat-id-' . $cId
    ];
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}
$csrf = $_SESSION['csrf_token'];

// Fetch upcoming events
$today = date('Y-m-d');
$stmt = $pdo->prepare("SELECT * FROM events_catalog WHERE event_date IS NULL OR event_date >= ? ORDER BY event_date ASC, created_at DESC");
$stmt->execute([$today]);
$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch working hours indexed by day_of_week (0=Sun..6=Sat)
$wh_rows = $pdo->query("SELECT day_of_week, is_open, open_time, close_time FROM working_hours")->fetchAll(PDO::FETCH_ASSOC);
$working_hours = [];
foreach ($wh_rows as $r) {
    $working_hours[(int)$r['day_of_week']] = [
        'is_open'    => (int)$r['is_open'],
        'open_time'  => $r['open_time'],
        'close_time' => $r['close_time']
    ];
}

// Fetch holiday periods
$holiday_periods = $pdo->query("SELECT from_date, to_date, note FROM holidays_periods ORDER BY from_date")->fetchAll(PDO::FETCH_ASSOC);

function j($v) {
    echo json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
}

// Fetch currency & events-specific service fee settings from general_settings table
$stmtGeneral = $pdo->query("SELECT * FROM general_settings WHERE id = 1");
$general = $stmtGeneral->fetch(PDO::FETCH_ASSOC) ?: [];
$rawSymbol = $general['currency_symbol'] ?? '€';
$currencySymbol = html_entity_decode($rawSymbol, ENT_QUOTES, 'UTF-8');
$currencyCode = $general['currency'] ?? 'EUR';

$serviceFeeType = $general['events_service_fee_type'] ?? 'percentage';
$serviceFeeAmount = (float)($general['events_service_fee_amount'] ?? 0.00);

// UI translations for events page & booking modal
$eventI18n = [
    'en' => [
        'upcoming_events'        => 'Upcoming Events',
        'no_events'              => 'No upcoming events available.',
        'date_tba'               => 'Date To Be Announced',
        'date_label'             => 'Date:',
        'price_label'            => 'Price:',
        'per_person'             => '/ person',
        'duration_label'         => 'Duration:',
        'minutes'                => 'minutes',
        'people_label'           => 'People:',
        'read_more'              => 'Read More',
        'book'                   => 'Book',
        'back_to_events'         => 'Back to all events',
        'book_event_title'       => 'Book Event',
        'book_prefix'            => 'Book: ',
        'step_1'                 => '1. Guests & Pricing',
        'step_2'                 => '2. Date & Time',
        'step_3'                 => '3. Your Info',
        'adults'                 => 'Adults *',
        'children'               => 'Children',
        'subtotal'               => 'Subtotal:',
        'digital_fee'            => 'Digital Service Fee',
        'online_total'           => 'Online Card Total:',
        'fee_note'               => 'Note: A digital service fee applies only to online checkout via Stripe. Paying in cash at the restaurant has <strong>0% service fee</strong>.',
        'next_step'              => 'Next Step →',
        'back'                   => '← Back',
        'booking_date'           => 'Booking Date *',
        'select_date_placeholder'=> 'Select date...',
        'booking_time'           => 'Booking Time *',
        'select_date_first'      => 'Select a date first',
        'no_times'               => 'No available times',
        'your_name'              => 'Your Name *',
        'email'                  => 'Email *',
        'phone'                  => 'Phone *',
        'special_req'            => 'Special Requirements',
        'stripe_note'            => 'Secure processing via Debit Card (Stripe)',
        'confirm_pay'            => 'Confirm & Pay',
        'err_title'              => 'Error',
        'err_min_guests'         => 'Minimum guests required is ',
        'err_select_date'        => 'Please select a booking date',
        'err_select_time'        => 'Please select a booking time',
        'created_title'          => 'Booking Created!',
        'redirecting'            => 'Redirecting to payment...',
        'booking_failed'         => 'Booking failed',
        'network_err'            => 'Network/server error. Please try again.'
    ],
    'pt' => [
        'upcoming_events'        => 'Próximos Eventos',
        'no_events'              => 'Não há eventos disponíveis de momento.',
        'date_tba'               => 'Data a Anunciar',
        'date_label'             => 'Data:',
        'price_label'            => 'Preço:',
        'per_person'             => '/ pessoa',
        'duration_label'         => 'Duração:',
        'minutes'                => 'minutos',
        'people_label'           => 'Pessoas:',
        'read_more'              => 'Saber Mais',
        'book'                   => 'Reservar',
        'back_to_events'         => 'Voltar a todos os eventos',
        'book_event_title'       => 'Reservar Evento',
        'book_prefix'            => 'Reservar: ',
        'step_1'                 => '1. Pessoas e Preço',
        'step_2'                 => '2. Data e Hora',
        'step_3'                 => '3. Os Seus Dados',
        'adults'                 => 'Adultos *',
        'children'               => 'Crianças',
        'subtotal'               => 'Subtotal:',
        'digital_fee'            => 'Taxa de Serviço Digital',
        'online_total'           => 'Total Checkout Online:',
        'fee_note'               => 'Nota: Aplica-se uma taxa de serviço digital apenas no checkout online via Stripe. O pagamento em numerário no restaurante tem <strong>0% de taxa de serviço</strong>.',
        'next_step'              => 'Seguinte →',
        'back'                   => '← Voltar',
        'booking_date'           => 'Data da Reserva *',
        'select_date_placeholder'=> 'Selecione a data...',
        'booking_time'           => 'Hora da Reserva *',
        'select_date_first'      => 'Selecione primeiro uma data',
        'no_times'               => 'Sem horários disponíveis',
        'your_name'              => 'O Seu Nome *',
        'email'                  => 'Email *',
        'phone'                  => 'Telefone *',
        'special_req'            => 'Pedidos Especiais',
        'stripe_note'            => 'Processamento seguro via Cartão de Débito (Stripe)',
        'confirm_pay'            => 'Confirmar e Pagar',
        'err_title'              => 'Erro',
        'err_min_guests'         => 'O número mínimo de pessoas é ',
        'err_select_date'        => 'Por favor, selecione uma data de reserva',
        'err_select_time'        => 'Por favor, selecione uma hora de reserva',
        'created_title'          => 'Reserva Criada!',
        'redirecting'            => 'A redirecionar para o pagamento...',
        'booking_failed'         => 'Falha ao criar a reserva',
        'network_err'            => 'Erro de rede/servidor. Tente novamente.'
    ],
    'de' => [
        'upcoming_events'        => 'Kommende Events',
        'no_events'              => 'Derzeit sind keine kommenden Events verfügbar.',
        'date_tba'               => 'Datum wird noch bekanntgegeben',
        'date_label'             => 'Datum:',
        'price_label'            => 'Preis:',
        'per_person'             => '/ Person',
        'duration_label'         => 'Dauer:',
        'minutes'                => 'Minuten',
        'people_label'           => 'Personen:',
        'read_more'              => 'Mehr Lesen',
        'book'                   => 'Buchen',
        'back_to_events'         => 'Zurück zu allen Events',
        'book_event_title'       => 'Event Buchen',
        'book_prefix'            => 'Buchen: ',
        'step_1'                 => '1. Gäste & Preis',
        'step_2'                 => '2. Datum & Uhrzeit',
        'step_3'                 => '3. Ihre Angaben',
        'adults'                 => 'Erwachsene *',
        'children'               => 'Kinder',
        'subtotal'               => 'Zwischensumme:',
        'digital_fee'            => 'Digitale Servicegebühr',
        'online_total'           => 'Online-Gesamtbetrag:',
        'fee_note'               => 'Hinweis: Eine digitale Servicegebühr fällt nur beim Online-Checkout über Stripe an. Bei Barzahlung im Restaurant beträgt die Servicegebühr <strong>0 %</strong>.',
        'next_step'              => 'Weiter →',
        'back'                   => '← Zurück',
        'booking_date'           => 'Buchungsdatum *',
        'select_date_placeholder'=> 'Datum wählen...',
        'booking_time'           => 'Buchungszeit *',
        'select_date_first'      => 'Zuerst ein Datum wählen',
        'no_times'               => 'Keine Zeiten verfügbar',
        'your_name'              => 'Ihr Name *',
        'email'                  => 'E-Mail *',
        'phone'                  => 'Telefon *',
        'special_req'            => 'Besondere Wünsche',
        'stripe_note'            => 'Sichere Abwicklung per Debitkarte (Stripe)',
        'confirm_pay'            => 'Bestätigen & Bezahlen',
        'err_title'              => 'Fehler',
        'err_min_guests'         => 'Die Mindestanzahl an Gästen beträgt ',
        'err_select_date'        => 'Bitte wählen Sie ein Buchungsdatum',
        'err_select_time'        => 'Bitte wählen Sie eine Buchungszeit',
        'created_title'          => 'Buchung Erstellt!',
        'redirecting'            => 'Weiterleitung zur Zahlung...',
        'booking_failed'         => 'Buchung fehlgeschlagen',
        'network_err'            => 'Netzwerk-/Serverfehler. Bitte versuchen Sie es erneut.'
    ],
    'es' => [
        'upcoming_events'        => 'Próximos Eventos',
        'no_events'              => 'No hay próximos eventos disponibles.',
        'date_tba'               => 'Fecha por Confirmar',
        'date_label'             => 'Fecha:',
        'price_label'            => 'Precio:',
        'per_person'             => '/ persona',
        'duration_label'         => 'Duración:',
        'minutes'                => 'minutos',
        'people_label'           => 'Personas:',
        'read_more'              => 'Leer Más',
        'book'                   => 'Reservar',
        'back_to_events'         => 'Volver a todos los eventos',
        'book_event_title'       => 'Reservar Evento',
        'book_prefix'            => 'Reservar: ',
        'step_1'                 => '1. Invitados y Precio',
        'step_2'                 => '2. Fecha y Hora',
        'step_3'                 => '3. Sus Datos',
        'adults'                 => 'Adultos *',
        'children'               => 'Niños',
        'subtotal'               => 'Subtotal:',
        'digital_fee'            => 'Tarifa de Servicio Digital',
        'online_total'           => 'Total Checkout Online:',
        'fee_note'               => 'Nota: Se aplica una tarifa de servicio digital solo en el checkout online mediante Stripe. El pago en efectivo en el restaurante tiene <strong>0 % de tarifa de servicio</strong>.',
        'next_step'              => 'Siguiente →',
        'back'                   => '← Atrás',
        'booking_date'           => 'Fecha de Reserva *',
        'select_date_placeholder'=> 'Seleccione fecha...',
        'booking_time'           => 'Hora de Reserva *',
        'select_date_first'      => 'Seleccione primero una fecha',
        'no_times'               => 'No hay horarios disponibles',
        'your_name'              => 'Su Nombre *',
        'email'                  => 'Correo electrónico *',
        'phone'                  => 'Teléfono *',
        'special_req'            => 'Requisitos Especiales',
        'stripe_note'            => 'Procesamiento seguro con tarjeta de débito (Stripe)',
        'confirm_pay'            => 'Confirmar y Pagar',
        'err_title'              => 'Error',
        'err_min_guests'         => 'El mínimo de personas requerido es ',
        'err_select_date'        => 'Por favor, seleccione una fecha de reserva',
        'err_select_time'        => 'Por favor, seleccione una hora de reserva',
        'created_title'          => '¡Reserva Creada!',
        'redirecting'            => 'Redirigiendo al pago...',
        'booking_failed'         => 'Error al crear la reserva',
        'network_err'            => 'Error de red/servidor. Inténtelo de nuevo.'
    ],
    'ua' => [
        'upcoming_events'        => 'Найближчі події',
        'no_events'              => 'Наразі немає доступних подій.',
        'date_tba'               => 'Дату буде оголошено',
        'date_label'             => 'Дата:',
        'price_label'            => 'Ціна:',
        'per_person'             => '/ особа',
        'duration_label'         => 'Тривалість:',
        'minutes'                => 'хвилин',
        'people_label'           => 'Гості:',
        'read_more'              => 'Детальніше',
        'book'                   => 'Забронювати',
        'back_to_events'         => 'Назад до всіх подій',
        'book_event_title'       => 'Бронювання події',
        'book_prefix'            => 'Бронювання: ',
        'step_1'                 => '1. Гості та вартість',
        'step_2'                 => '2. Дата та час',
        'step_3'                 => '3. Ваші дані',
        'adults'                 => 'Дорослі *',
        'children'               => 'Діти',
        'subtotal'               => 'Проміжний підсумок:',
        'digital_fee'            => 'Плата за цифровий сервіс',
        'online_total'           => 'Разом при онлайн-оплаті:',
        'fee_note'               => 'Примітка: Плата за цифровий сервіс застосовується лише при онлайн-оплаті через Stripe. Оплата готівкою в ресторані має <strong>0% плати за сервіс</strong>.',
        'next_step'              => 'Далі →',
        'back'                   => '← Назад',
        'booking_date'           => 'Дата бронювання *',
        'select_date_placeholder'=> 'Оберіть дату...',
        'booking_time'           => 'Час бронювання *',
        'select_date_first'      => 'Спочатку оберіть дату',
        'no_times'               => 'Немає доступного часу',
        'your_name'              => 'Ваше ім’я *',
        'email'                  => 'Email *',
        'phone'                  => 'Телефон *',
        'special_req'            => 'Особливі побажання',
        'stripe_note'            => 'Безпечна оплата дебетовою карткою через Stripe',
        'confirm_pay'            => 'Підтвердити та оплатити',
        'err_title'              => 'Помилка',
        'err_min_guests'         => 'Мінімальна кількість гостей: ',
        'err_select_date'        => 'Будь ласка, оберіть дату бронювання',
        'err_select_time'        => 'Будь ласка, оберіть час бронювання',
        'created_title'          => 'Бронювання створено!',
        'redirecting'            => 'Перехід до оплати...',
        'booking_failed'         => 'Не вдалося створити бронювання',
        'network_err'            => 'Помилка мережі/сервера. Спробуйте ще раз.'
    ]
];
$evT = $eventI18n[$lang] ?? $eventI18n['en'];

/**
 * 4. STATIC PAGE CONTENT
 */
$target_slug = 'events';

$stmt_page = $pdo->prepare("SELECT id FROM static_pages WHERE slug = ? LIMIT 1");
$stmt_page->execute([$target_slug]);
$parent = $stmt_page->fetch(PDO::FETCH_ASSOC);

if (!$parent) {
    http_response_code(404);
    die("<h1>Page not found</h1>");
}

$page_id = $parent['id'];

$stmt_trans = $pdo->prepare("SELECT title, meta_description, meta_keywords, content FROM static_page_translations WHERE page_id = ? AND language = ? LIMIT 1");
$stmt_trans->execute([$page_id, $lang]);
$page = $stmt_trans->fetch(PDO::FETCH_ASSOC);

if (!$page || empty($page['content'])) {
    $stmt_trans->execute([$page_id, 'en']);
    $page = $stmt_trans->fetch(PDO::FETCH_ASSOC);
}

if (!$page) {
    http_response_code(404);
    die("<h1>Page not found</h1>");
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>" class="scroll-smooth">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />

  <title><?= htmlspecialchars($page['title']) ?></title>
  <meta name="description" content="<?= htmlspecialchars($page['meta_description']) ?>">

  <?php if (!empty($page['meta_keywords'])): ?>
      <meta name="keywords" content="<?= htmlspecialchars($page['meta_keywords']) ?>">
  <?php endif; ?>

  <meta name="robots" content="index, follow">
  <link rel="canonical" href="https://tomikrestaurant.com/">
  <meta property="og:title" content="<?= htmlspecialchars($page['title']) ?>">
  <meta property="og:description" content="<?= htmlspecialchars($page['meta_description']) ?>">
  <meta property="og:image" content="https://tomikrestaurant.com/images/logo_tomik.png">
  <meta property="og:url" content="https://tomikrestaurant.com/events.php?lang=<?= htmlspecialchars($lang) ?>">
  <meta property="og:type" content="website">

  <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <link rel="icon" href="images/favicon.png" type="image/x-icon">
  <link rel="stylesheet" href="css/tailwind.css">
  <link rel="stylesheet" href="css/main.css">
  <link rel="stylesheet" href="css/colors.css">
  <link rel="stylesheet" href="fonts/icofont/icofont.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:ital,wght@0,100..900;1,100..900&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script>
    tailwind.config = {
      darkMode: 'class',
      theme: {
        extend: {
          colors: {
            brand: { 500: '#f97316', 600: '#ea580c', 700: '#c2410c' }
          }
        }
      }
    }
  </script>
  <style>
    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
    }

    h1, h2, h3, h4, h5, h6, .font-heading {
      font-family: 'Poppins', sans-serif;
    }

    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

    .step-content {
      display: none;
    }
    .step-content.active {
      display: block;
    }
  </style>
</head>
<body class="bg-brand-surface text-brand-dark font-sans min-h-screen flex flex-col">

<?php require_once __DIR__ . '/header.php'; ?>

<!-- MAIN CONTENT -->
<main class="bg-white flex-1 p-5 sm:p-6 lg:p-8 space-y-8">
    <div class="max-w-7xl mx-auto py-6">
        <?= $page['content'] ?>

        <h2 class="text-3xl font-bold text-center mb-10 mt-12"><?= htmlspecialchars($evT['upcoming_events']) ?></h2>

        <?php if (count($events) === 0): ?>
          <p class="text-center text-gray-600 text-lg"><?= htmlspecialchars($evT['no_events']) ?></p>
        <?php else: ?>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 md:gap-8 items-stretch">
            <?php foreach ($events as $event):
              $date_display = $event['event_date'] ? date('F j, Y', strtotime($event['event_date'])) : $evT['date_tba'];
              $eventImg = !empty($event['image']) ? $event['image'] : (!empty($event['event_image']) ? $event['event_image'] : 'images/icons/default.jpg');

              $cleanDesc = strip_tags($event['event_description']);
              if (mb_strlen($cleanDesc) > 350) {
                  $shortDesc = mb_substr($cleanDesc, 0, 350) . '...';
              } else {
                  $shortDesc = $cleanDesc;
              }
            ?>
              <div class="bg-white rounded-xl shadow-md hover:shadow-xl transition-shadow duration-300 overflow-hidden flex flex-col border border-gray-100 h-full">
                <div style="height: 200px; min-height: 200px; max-height: 200px;" class="w-full relative bg-gray-100 overflow-hidden">
                  <img src="<?= htmlspecialchars($eventImg) ?>" alt="<?= htmlspecialchars($event['event_name']) ?>" class="w-full h-full object-cover absolute inset-0">
                </div>

                <div class="p-6 flex-1 flex flex-col">
                  <h3 class="text-2xl font-bold mb-3 text-gray-800"><?= htmlspecialchars($event['event_name']) ?></h3>
                  <p class="text-gray-600 mb-2"><strong><?= htmlspecialchars($evT['date_label']) ?></strong> <?= htmlspecialchars($date_display) ?></p>
                  <p class="text-gray-600 mb-2"><strong><?= htmlspecialchars($evT['price_label']) ?></strong> <?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?><?= number_format($event['event_price_per_person'], 2) ?> <?= htmlspecialchars($evT['per_person']) ?></p>
                  <p class="text-gray-600 mb-2"><strong><?= htmlspecialchars($evT['duration_label']) ?></strong> <?= (int)$event['event_duration'] ?> <?= htmlspecialchars($evT['minutes']) ?></p>
                  <p class="text-gray-600 mb-4"><strong><?= htmlspecialchars($evT['people_label']) ?></strong> <?= (int)$event['min_people'] ?> – <?= $event['max_people'] ? (int)$event['max_people'] : '∞' ?></p>

                  <p class="text-gray-600 mb-6 flex-1"><?= htmlspecialchars($shortDesc) ?></p>

                  <div class="flex items-center gap-3 mt-auto">
                    <a href="event_info.php?lang=<?= htmlspecialchars($lang) ?>&id=<?= (int)$event['id'] ?>" class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-800 font-bold py-3 px-4 rounded-lg transition-colors text-center flex items-center justify-center gap-2">
                      <i class="icofont-info-circle"></i> <?= htmlspecialchars($evT['read_more']) ?>
                    </a>
                    <button
                      type="button"
                      class="flex-1 bg-green-600 text-white font-bold py-3 px-4 rounded-lg hover:bg-green-700 transition-colors book-btn flex items-center justify-center gap-2"
                      data-id="<?= (int)$event['id'] ?>"
                      data-name="<?= htmlspecialchars($event['event_name'], ENT_QUOTES) ?>"
                      data-description="<?= htmlspecialchars($event['event_description']) ?>"
                      data-price="<?= number_format($event['event_price_per_person'], 2, '.', '') ?>"
                      data-min="<?= (int)$event['min_people'] ?>"
                      data-max="<?= $event['max_people'] !== null ? (int)$event['max_people'] : 0 ?>"
                    ><i class="icofont-calendar"></i> <?= htmlspecialchars($evT['book']) ?></button>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
    </div>
</main>

<!-- STEP-BY-STEP BOOKING MODAL -->
<div id="booking-modal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
    <div class="bg-white p-6 sm:p-8 rounded-2xl shadow-2xl max-w-lg w-full relative mx-4">
        <button type="button" id="modal-close" class="absolute top-4 right-4 text-gray-400 hover:text-black text-2xl font-bold">✕</button>

        <h2 id="modal-title" class="text-2xl font-bold mb-2 text-gray-900"><?= htmlspecialchars($evT['book_event_title']) ?></h2>

        <div class="flex items-center justify-between mb-6 text-xs font-semibold text-gray-500 border-b pb-3">
            <span id="step-indicator-1" class="text-green-600 font-bold"><?= htmlspecialchars($evT['step_1']) ?></span>
            <span>→</span>
            <span id="step-indicator-2"><?= htmlspecialchars($evT['step_2']) ?></span>
            <span>→</span>
            <span id="step-indicator-3"><?= htmlspecialchars($evT['step_3']) ?></span>
        </div>

        <form id="booking-form" class="space-y-4" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>" />
            <input type="hidden" name="event_id" id="event_id" />

            <!-- STEP 1: Guests & Options -->
            <div class="step-content active" data-step="1">
                <div class="space-y-4">
                    <div>
                        <label class="block font-semibold text-gray-700 mb-1"><?= htmlspecialchars($evT['adults']) ?></label>
                        <input type="number" id="num_people" name="num_people" min="1" value="1" required class="w-full border rounded-xl px-4 py-2.5 focus:ring-2 focus:ring-green-500 outline-none" />
                    </div>
                    <div>
                        <label class="block font-semibold text-gray-700 mb-1"><?= htmlspecialchars($evT['children']) ?></label>
                        <input type="number" id="num_children" name="num_children" min="0" value="0" class="w-full border rounded-xl px-4 py-2.5 focus:ring-2 focus:ring-green-500 outline-none" />
                    </div>

                    <div class="bg-gray-50 p-4 rounded-xl border border-gray-100 space-y-2 text-sm text-slate-600">
                        <div class="flex justify-between">
                            <span><?= htmlspecialchars($evT['subtotal']) ?></span>
                            <span id="subtotal_display"><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?>0.00</span>
                        </div>
                        <?php if ($serviceFeeAmount > 0): ?>
                        <div class="flex justify-between items-center">
                            <span><?= htmlspecialchars($evT['digital_fee']) ?> (<span id="fee_percentage_label"><?= $serviceFeeAmount ?></span><?= $serviceFeeType === 'percentage' ? '%' : '' ?>):</span>
                            <span id="service_fee_display"><?= htmlspecialchars($currencySymbol, ENT_QUOTES, 'UTF-8') ?>0.00</span>
                        </div>
                        <?php endif; ?>
                        <div class="border-t border-gray-200 pt-2 flex justify-between items-center font-bold text-base text-gray-900">
                            <span><?= htmlspecialchars($evT['online_total']) ?></span>
                            <input type="text" id="total_price" name="total_price" readonly class="bg-transparent font-bold text-xl text-green-700 text-right w-32 outline-none" />
                        </div>
                        <?php if ($serviceFeeAmount > 0): ?>
                        <p class="text-xs text-center text-amber-600 mt-2 italic bg-amber-50 p-2 rounded border border-amber-100">
                            <i class="icofont-info-circle"></i> <?= $evT['fee_note'] ?>
                        </p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="mt-6 flex justify-end">
                    <button type="button" id="next-to-step-2" class="bg-green-600 text-white px-6 py-3 rounded-xl font-bold hover:bg-green-700 transition"><?= htmlspecialchars($evT['next_step']) ?></button>
                </div>
            </div>

            <!-- STEP 2: Date & Time Selection -->
            <div class="step-content" data-step="2">
                <div class="space-y-4">
                    <div>
                        <label class="block font-semibold text-gray-700 mb-1"><?= htmlspecialchars($evT['booking_date']) ?></label>
                        <input type="text" id="booking_date" name="booking_date" required placeholder="<?= htmlspecialchars($evT['select_date_placeholder']) ?>" class="w-full border rounded-xl px-4 py-2.5 bg-white cursor-pointer" />
                    </div>
                    <div>
                        <label class="block font-semibold text-gray-700 mb-1"><?= htmlspecialchars($evT['booking_time']) ?></label>
                        <select id="booking_time" name="booking_time" required class="w-full border rounded-xl px-4 py-2.5 bg-white">
                            <option value=""><?= htmlspecialchars($evT['select_date_first']) ?></option>
                        </select>
                    </div>
                </div>
                <div class="mt-6 flex justify-between">
                    <button type="button" class="prev-step bg-gray-200 text-gray-700 px-6 py-3 rounded-xl font-bold hover:bg-gray-300 transition"><?= htmlspecialchars($evT['back']) ?></button>
                    <button type="button" id="next-to-step-3" class="bg-green-600 text-white px-6 py-3 rounded-xl font-bold hover:bg-green-700 transition"><?= htmlspecialchars($evT['next_step']) ?></button>
                </div>
            </div>

            <!-- STEP 3: Customer Information & Final Submit -->
            <div class="step-content" data-step="3">
                <div class="space-y-4">
                    <div>
                        <label class="block font-semibold text-gray-700 mb-1"><?= htmlspecialchars($evT['your_name']) ?></label>
                        <input type="text" name="customer_name" id="customer_name" required class="w-full border rounded-xl px-4 py-2.5" />
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block font-semibold text-gray-700 mb-1"><?= htmlspecialchars($evT['email']) ?></label>
                            <input type="email" name="customer_email" id="customer_email" required class="w-full border rounded-xl px-4 py-2.5" />
                        </div>
                        <div>
                            <label class="block font-semibold text-gray-700 mb-1"><?= htmlspecialchars($evT['phone']) ?></label>
                            <input type="tel" name="customer_phone" id="customer_phone" required class="w-full border rounded-xl px-4 py-2.5" />
                        </div>
                    </div>
                    <div>
                        <label class="block font-semibold text-gray-700 mb-1"><?= htmlspecialchars($evT['special_req']) ?></label>
                        <textarea name="customer_requirements" rows="2" class="w-full border rounded-xl px-4 py-2.5"></textarea>
                    </div>
                    <div>
                        <input type="hidden" name="payment_method" value="stripe">
                        <p class="text-xs text-gray-500"><i class="icofont-shield-alt text-terra icofont-lg"></i> <?= htmlspecialchars($evT['stripe_note']) ?></p>
                    </div>
                </div>
                <div class="mt-6 flex justify-between items-center">
                    <button type="button" class="prev-step bg-gray-200 text-gray-700 px-6 py-3 rounded-xl font-bold hover:bg-gray-300 transition"><?= htmlspecialchars($evT['back']) ?></button>
                    <button type="submit" class="bg-green-600 text-white px-8 py-3 rounded-xl font-bold hover:bg-green-700 transition flex items-center gap-2">
                        <i class="icofont-credit-card"></i> <?= htmlspecialchars($evT['confirm_pay']) ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(() => {
    const workingHours = <?= json_encode($working_hours) ?>;
    const holidayPeriods = <?= json_encode($holiday_periods) ?>;
    const currencySymbol = <?= json_encode($currencySymbol, JSON_UNESCAPED_UNICODE) ?>;
    const serviceFeeType = <?= json_encode($serviceFeeType) ?>;
    const serviceFeeAmount = <?= json_encode($serviceFeeAmount) ?>;
    const evI18n = <?= json_encode($evT, JSON_UNESCAPED_UNICODE) ?>;

    const modal = document.getElementById('booking-modal');
    const modalTitle = document.getElementById('modal-title');
    const eventIdInput = document.getElementById('event_id');
    const bookingDateInput = document.getElementById('booking_date');
    const bookingTimeSelect = document.getElementById('booking_time');
    const numPeopleInput = document.getElementById('num_people');
    const numChildrenInput = document.getElementById('num_children');
    const subtotalDisplay = document.getElementById('subtotal_display');
    const serviceFeeDisplay = document.getElementById('service_fee_display');
    const totalPriceInput = document.getElementById('total_price');
    const bookingForm = document.getElementById('booking-form');

    let currentPrice = 0;
    let currentMin = 1;
    let currentMax = 0;
    let currentStep = 1;

    const dayMap = {
        "sunday": 0, "monday": 1, "tuesday": 2, "wednesday": 3,
        "thursday": 4, "friday": 5, "saturday": 6
    };

    function showStep(step) {
        currentStep = step;
        document.querySelectorAll('.step-content').forEach(el => {
            el.classList.toggle('active', parseInt(el.dataset.step) === step);
        });

        document.getElementById('step-indicator-1').style.color = step === 1 ? '#059669' : '#6b7280';
        document.getElementById('step-indicator-2').style.color = step === 2 ? '#059669' : '#6b7280';
        document.getElementById('step-indicator-3').style.color = step === 3 ? '#059669' : '#6b7280';
    }

    function isHoliday(date) {
        const d = new Date(date + 'T00:00:00');
        return holidayPeriods.some(p => {
            const from = new Date(p.from_date + 'T00:00:00');
            const to = new Date(p.to_date + 'T23:59:59');
            return d >= from && d <= to;
        });
    }

    function toMinutes(t) {
        const [h, m] = t.split(':').map(Number);
        return h * 60 + m;
    }

    function getSlotsForDay(dayIndex) {
        const wh = workingHours[dayIndex];
        if (!wh || wh.is_open !== 1) return [];
        const start = toMinutes(wh.open_time);
        const end = toMinutes(wh.close_time);
        const slots = [];
        for (let m = start; m < end; m += 30) {
            const hh = String(Math.floor(m / 60)).padStart(2, '0');
            const mm = String(m % 60).padStart(2, '0');
            slots.push(`${hh}:${mm}`);
        }
        return slots;
    }

    function calculateTotal() {
        const adults = parseInt(numPeopleInput.value) || 0;
        const children = parseInt(numChildrenInput.value) || 0;
        const subtotal = currentPrice * (adults + children);

        let serviceFeeTotal = 0;
        if (serviceFeeAmount > 0) {
            if (serviceFeeType === 'percentage') {
                serviceFeeTotal = subtotal * (serviceFeeAmount / 100);
            } else {
                serviceFeeTotal = serviceFeeAmount;
            }
        }

        const grandTotal = subtotal + serviceFeeTotal;

        subtotalDisplay.textContent = currencySymbol + subtotal.toFixed(2);
        if (serviceFeeDisplay) serviceFeeDisplay.textContent = currencySymbol + serviceFeeTotal.toFixed(2);
        totalPriceInput.value = currencySymbol + grandTotal.toFixed(2);
    }

    function validatePeople() {
        if ((parseInt(numPeopleInput.value) || 0) < currentMin) numPeopleInput.value = currentMin;
        if (currentMax > 0 && (parseInt(numPeopleInput.value) || 0) > currentMax) numPeopleInput.value = currentMax;
        calculateTotal();
    }

    document.querySelectorAll('.book-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            currentPrice = parseFloat(btn.dataset.price);
            currentMin = parseInt(btn.dataset.min);
            currentMax = parseInt(btn.dataset.max);

            modalTitle.textContent = evI18n.book_prefix + btn.dataset.name;
            eventIdInput.value = btn.dataset.id;
            numPeopleInput.min = currentMin;
            numPeopleInput.value = currentMin;
            numChildrenInput.value = 0;
            calculateTotal();
            showStep(1);

            const eventText = (btn.dataset.name + " " + (btn.dataset.description || "")).toLowerCase();
            let restrictedDay = null;

            for (const [dayName, dayNum] of Object.entries(dayMap)) {
                if (eventText.includes(dayName)) {
                    restrictedDay = dayNum;
                    break;
                }
            }

            if (bookingDateInput._flatpickr) {
                bookingDateInput._flatpickr.destroy();
            }
            bookingTimeSelect.innerHTML = `<option value="">${evI18n.select_date_first}</option>`;

            flatpickr(bookingDateInput, {
                dateFormat: 'Y-m-d',
                minDate: 'today',
                disable: [
                    function(date) {
                        const today = new Date();
                        today.setHours(0,0,0,0);
                        if (date < today) return true;
                        if (isHoliday(date.toISOString().slice(0,10))) return true;
                        const day = date.getDay();
                        if (restrictedDay !== null && day !== restrictedDay) return true;
                        const wh = workingHours[day];
                        return !(wh && wh.is_open === 1 && wh.open_time && wh.close_time);
                    }
                ],
                onChange: (selectedDates) => {
                    if (!selectedDates.length) {
                        bookingTimeSelect.innerHTML = `<option value="">${evI18n.select_date_first}</option>`;
                        return;
                    }
                    const day = selectedDates[0].getDay();
                    const slots = getSlotsForDay(day);
                    if (slots.length === 0) {
                        bookingTimeSelect.innerHTML = `<option value="">${evI18n.no_times}</option>`;
                        return;
                    }
                    bookingTimeSelect.innerHTML = '';
                    slots.forEach(slot => {
                        const opt = document.createElement('option');
                        opt.value = slot;
                        opt.textContent = slot;
                        bookingTimeSelect.appendChild(opt);
                    });
                }
            });

            modal.classList.remove('hidden');
            modal.classList.add('flex');
        });
    });

    document.getElementById('next-to-step-2').addEventListener('click', () => {
        if ((parseInt(numPeopleInput.value) || 0) < currentMin) {
            Swal.fire(evI18n.err_title, `${evI18n.err_min_guests}${currentMin}`, 'error');
            return;
        }
        showStep(2);
    });

    document.getElementById('next-to-step-3').addEventListener('click', () => {
        if (!bookingDateInput.value) {
            Swal.fire(evI18n.err_title, evI18n.err_select_date, 'error');
            return;
        }
        if (!bookingTimeSelect.value) {
            Swal.fire(evI18n.err_title, evI18n.err_select_time, 'error');
            return;
        }
        showStep(3);
    });

    document.querySelectorAll('.prev-step').forEach(btn => {
        btn.addEventListener('click', () => {
            showStep(currentStep - 1);
        });
    });

    document.getElementById('modal-close').addEventListener('click', () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    });

    numPeopleInput.addEventListener('input', validatePeople);
    numChildrenInput.addEventListener('input', calculateTotal);

    bookingForm.addEventListener('submit', async e => {
        e.preventDefault();
        const fd = new FormData(bookingForm);

        try {
            const res = await fetch('superadm/events_save.php', { method: 'POST', body: fd });
            const json = await res.json();

            if (json.status === 'ok' && json.redirect) {
                Swal.fire({
                    icon: 'success',
                    title: evI18n.created_title,
                    text: evI18n.redirecting,
                    timer: 2000,
                    showConfirmButton: false,
                    willClose: () => window.location.href = json.redirect
                });
            } else {
                Swal.fire(evI18n.err_title, json.msg || evI18n.booking_failed, 'error');
            }
        } catch (err) {
            console.error(err);
            Swal.fire(evI18n.err_title, evI18n.network_err, 'error');
        }
    });
})();
</script>

<?php
  require_once __DIR__ . '/statistics.php';
  require_once __DIR__ . '/nocopy.php';
?>
<!-- Back to Top Button -->
<button id="back-to-top" type="button" class="fixed bottom-6 right-6 z-50 w-12 h-12 flex items-center justify-center rounded bg-black/80 text-white shadow-lg hover:bg-black hover:scale-110 transition-all duration-300 opacity-0 invisible pointer-events-none">
  <i class="icofont-curved-up text-white"></i>
</button>

<?php require_once __DIR__ . '/footer.php'; ?>
</body>
</html>