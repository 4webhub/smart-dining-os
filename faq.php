<?php
/**
 * 1. FIREWALL & SECURITY
 */
require_once __DIR__ . '/phpshield/phpshield.php';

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
 * 2. SESSION & CONFIG
 */
session_start();
require_once __DIR__ . '/superadm/config_admin.php';

// Extract dynamic, translated categories list once for reusable access across sidebar and header
$categoriesList = [];
$catQuery = $pdo->query("SELECT id, name, description, image FROM categories ORDER BY name ASC");

while ($cat = $catQuery->fetch(PDO::FETCH_ASSOC)) {
    $cId = $cat['id'];
    $displayedName = $cat['name'];
    $displayedDesc = $cat['description'] ?? '';

    if (!empty($lang) && $lang !== 'en') {
        $transStmt = $pdo->prepare("SELECT name FROM category_translations WHERE category_id = ? AND language = ?");
        $transStmt->execute([$cId, $lang]);
        $trans = $transStmt->fetch(PDO::FETCH_ASSOC);
        if (!empty($trans['name'])) {
            $displayedName = $trans['name'];
        }
    }

    $categoriesList[] = [
        'id'          => $cId,
        'name'        => $displayedName,
        'description' => $displayedDesc,
        'image'       => !empty($cat['image']) ? $cat['image'] : 'images/icons/default.jpg',
        'anchor'      => 'cat-id-' . $cId
    ];
}
// Extract dynamic, translated categories list once for reusable access across sidebar and header
// Fetch restaurant info
$stmt2 = $pdo->query("SELECT * FROM admin_settings LIMIT 1");
$adminInfo = $stmt2->fetch(PDO::FETCH_ASSOC) ?: [];
/**
 * 3. LANGUAGE SYSTEM
 */
$allowed_languages = ['en', 'pt', 'de', 'es', 'ua'];
$lang = $_GET['lang'] ?? $_SESSION['lang'] ?? 'en';

if (!in_array($lang, $allowed_languages)) {
    $lang = 'en';
}
$_SESSION['lang'] = $lang;

// Helper for the selector
// Helper for the selector
//$current_page = basename($_SERVER['PHP_SELF']);
$current_script = basename($_SERVER['PHP_SELF'], ".php");
// If we are on index.php, the slug is empty. 
// If we are on terms.php, the slug is "-terms"
$url_slug = ($current_script === 'index') ? '' : '-' . $current_script;

$languages = [
    'en' => '&#127468;&#127468; EN',
    'pt' => '&#127477;&#127481; PT',
    'de' => '&#127465;&#127466; DE',
    'es' => '&#127466;&#127480; ES',
    'ua' => '&#127482;&#127462; UA'
];
/**
 * 4. DATABASE SELECTION (WORKING LOGIC)
 */
$target_slug = 'faq';

// STEP A: Find the Parent Page ID
$stmt_page = $pdo->prepare("SELECT id FROM static_pages WHERE slug = ? LIMIT 1");
$stmt_page->execute([$target_slug]);
$parent = $stmt_page->fetch(PDO::FETCH_ASSOC);

if (!$parent) {
    http_response_code(404);
    die("<h1>Page not found</h1>");
}

$page_id = $parent['id'];

// STEP B: Find the Translation for the requested language
$stmt_trans = $pdo->prepare("SELECT title, meta_description, meta_keywords, content FROM static_page_translations WHERE page_id = ? AND language = ? LIMIT 1");
$stmt_trans->execute([$page_id, $lang]);
$page = $stmt_trans->fetch(PDO::FETCH_ASSOC);

// STEP C: FALLBACK TO ENGLISH (If translation is missing or content is empty)
if (!$page || empty($page['content'])) {
    $stmt_trans->execute([$page_id, 'en']);
    $page = $stmt_trans->fetch(PDO::FETCH_ASSOC);
}

if (!$page) {
    http_response_code(404);
    ?>
    
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <script src="https://cdn.tailwindcss.com"></script>
        <title>Page not found</title>
    </head>

    <body class="bg-gray-50 flex items-center justify-center min-h-screen">

        <div class="text-center max-w-md px-6">

            <div class="text-6xl font-bold text-red-600 mb-4">
                404
            </div>

            <h1 class="text-2xl font-semibold text-gray-900 mb-3">
                Page not found
            </h1>

            <p class="text-gray-600 mb-6">
                Sorry, the page you are looking for doesnâ€™t exist or has been moved.
            </p>

            <a href="/"
               class="inline-block bg-red-600 text-white px-6 py-3 rounded-xl hover:bg-red-700 transition">
                Go back home
            </a>

        </div>

    </body>
    </html>

    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>" class="scroll-smooth">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
     
    <!-- Dynamic SEO from Database -->
    <title><?= htmlspecialchars($page['title']) ?></title>
    <meta name="description" content="<?= htmlspecialchars($page['meta_description']) ?>">
    
    <?php if (!empty($page['meta_keywords'])): ?>
        <meta name="keywords" content="<?= htmlspecialchars($page['meta_keywords']) ?>">
    <?php endif; ?>
    
  <!-- Open Graph -->
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="https://tomikrestaurant.com/">
  <meta property="og:title" content="<?= htmlspecialchars($page['title']) ?>">
  <meta property="og:description" content="<?= htmlspecialchars($page['meta_description']) ?>">
  <meta property="og:image" content="https://tomikrestaurant.com/images/logo_tomik.png">
  <meta property="og:url" content="https://tomikrestaurant.com/about.php?lang=<?= $lang ?>">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="<?= 
       $lang === 'pt' ? 'pt_PT' : (
       $lang === 'de' ? 'de_DE' : (
       $lang === 'es' ? 'es_ES' : (
       $lang === 'ua' ? 'uk_UA' :  'en_GB'))) 
    ?>">

 <!-- Favicon & PWA basics (small but helpful) -->
<link rel="icon" href="images/favicon.png" type="image/x-icon">
<link rel="stylesheet" href="css/tailwind.css">
<link rel="stylesheet" href="css/main.css">
<link rel="stylesheet" href="css/colors.css">    
<link rel="stylesheet" href="fonts/icofont/icofont.min.css">    
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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
  /* Base body font */
  body { 
    font-family: 'Plus Jakarta Sans', sans-serif; 
  }

  /* Headings & Brand Titles */
  h1, h2, h3, h4, h5, h6, .font-heading { 
    font-family: 'Poppins', sans-serif; 
  }

  /* Scrollbar utilities */
  .no-scrollbar::-webkit-scrollbar { display: none; }
  .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
</style>
</head>
<body class="bg-brand-surface text-brand-dark font-sans min-h-screen flex flex-col">

<?php require_once __DIR__ . '/header.php'; ?>
<!-- PAGE CONTENT -->

        <main class="flex-1 py-12 px-4 md:px-8">
            <?= $page['content'] ?>   <!-- This is the important line -->
        </main>
   <?php 
     require_once __DIR__ . '/nocopy.php';
     require_once __DIR__ . '/cookies.php'; // HTML output stays at bottom
   ?>
        
<?php
// Fetch 5 random reviews with user names
$stmt = $pdo->query("
    SELECT r.*, u.name 
    FROM reviews r 
    JOIN users u ON r.user_id = u.id 
    ORDER BY RAND() 
    LIMIT 5
");
$random_reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate average for the header
$avg_stmt = $pdo->query("SELECT AVG(CAST(ratting AS UNSIGNED)) as avg_rating, COUNT(*) as total FROM reviews");
$stats = $avg_stmt->fetch(PDO::FETCH_ASSOC);
$average = round($stats['avg_rating'], 1) ?: '0.0';
?>

<section id="reviews" class="py-16 lg:py-20 bg-sand border-t border-clay">
  <div class="max-w-7xl mx-auto px-6 lg:px-12">

    <div class="flex flex-col lg:flex-row lg:items-end justify-between mb-12 gap-5 reveal">
      <div>
        <span class="text-[.65rem] font-bold uppercase tracking-[.25em] text-terra mb-3 block">Guest Reviews</span>
        <h2 class="serif font-semibold text-bark leading-tight" style="font-size:clamp(1.9rem,3.8vw,2.9rem);">What our guests <em class="italic" style="color:var(--terra);">say</em></h2>
      </div>
      
      <div class="flex items-center gap-3.5 bg-white border border-clay rounded-2xl px-5 py-3.5 self-start lg:self-auto shadow-sm">
        <div class="text-center">
          <p class="serif text-[2rem] font-semibold text-bark leading-none"><?= $average ?></p>
          <p class="stars text-sm mt-0.5" style="color:#f97316;">
            <i class="icofont-star"></i><i class="icofont-star"></i><i class="icofont-star"></i><i class="icofont-star"></i><i class="icofont-star"></i>
          </p>
        </div>
        <div class="w-px h-10 bg-clay"></div>
        <div>
          <p class="text-xs font-semibold text-bark">Guest Rating</p>
          <p class="text-[.68rem] text-bark-mid mt-0.5">Based on <?= $stats['total'] ?> reviews</p>
          <a href="en-testimonials.html" class="text-[.63rem] text-terra font-bold hover:underline flex items-center gap-1">
            View All Reviews <i class="icofont-arrow-right"></i>
          </a>
        </div>
      </div>
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-5">
      <?php foreach($random_reviews as $index => $rev): ?>
      <div class="card bg-white border border-clay rounded-2xl p-6 flex flex-col reveal d<?= $index+1 ?>">
        <div class="flex items-start justify-between mb-4">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-full bg-terra/12 flex items-center justify-center serif font-semibold text-terra">
                <?= strtoupper(substr($rev['name'] ?? 'G', 0, 1)) ?>
            </div>
            <div>
                <p class="font-semibold text-bark text-sm"><?= htmlspecialchars($rev['name']) ?></p>
                <p class="text-[.65rem] text-bark-mid/55">Verified Guest</p>
            </div>
          </div>
          <span class="stars text-sm" style="color:#f97316;">
              <?= str_repeat('<i class="icofont-star"></i>', (int)$rev['ratting']) ?>
              <?= str_repeat('<i class="icofont-star" style="opacity:0.2;"></i>', 5 - (int)$rev['ratting']) ?>
          </span>
        </div>
        <p class="text-bark-mid text-sm leading-relaxed flex-1 italic">"<?= htmlspecialchars($rev['comment']) ?>"</p>
        <div class="flex items-center gap-2 mt-5 pt-4 border-t border-clay">
           <i class="icofont-clock-time text-bark-mid/40 text-xs"></i>
           <p class="text-[.63rem] text-bark-mid/45"><?= date('d.m.Y', strtotime($rev['created_at'])) ?></p>
        </div>
      </div>
      <?php endforeach; ?>

      <div class="card rounded-2xl p-6 border border-clay flex flex-col items-center justify-center text-center reveal d3 gap-4" style="background:var(--sand);">
        <div class="stars text-2xl" style="color:#f97316;">
            <i class="icofont-star"></i><i class="icofont-star"></i><i class="icofont-star"></i><i class="icofont-star"></i><i class="icofont-star"></i>
        </div>
        <div>
          <p class="serif font-semibold text-bark text-xl">Loved your visit?</p>
          <p class="text-bark-mid text-xs mt-1.5 leading-relaxed">Share your experience with our community!</p>
        </div>
        <?php if(isset($_SESSION['user_id'])): ?>
            <a href="user/reviews.php" class="btn bg-bark text-white font-bold px-8 py-3.5 rounded transition-all text-sm uppercase tracking-widest">Post a Review</a>
        <?php else: ?>
            <div class="flex flex-col gap-2 w-full">
                <a href="login.php" class="btn bg-bark text-white font-bold px-8 py-3.5 rounded text-sm uppercase">Login to Review</a>
                <a href="register.php" class="text-xs text-bark-mid hover:text-terra underline">Create Account</a>
            </div>
        <?php endif; ?>
      </div>

    </div>
  </div>
</section>
 
      <!-- Example content block -->
    <section id="article" class="py-16 lg:py-20 bg-sand border-t border-clay">
      <div class="max-w-7xl mx-auto px-6 lg:px-12">
<article class="bg-white p-6 rounded-xl border text-sm text-gray-600">
  <h2 class="font-semibold text-brand-dark mb-3 text-lg">
    Welcome to TOMIK â€“ Your Gluten-Free Home in Praia da Luz
  </h2>
  <p class="mb-5">
    TOMIK Restaurant & Snack-Bar in Praia da Luz, Algarve, has been serving fresh, high-quality gluten-free, vegetarian, and vegan dishes since 2011. 
    Enjoy handmade burgers, healthy breakfasts, all-day brunch, and takeaway meals, all made with locally sourced Algarve ingredients. 
  </p>
  <p class="mb-6">
    Our family-friendly, safe dining environment makes TOMIK the go-to gluten-free restaurant in Luz, Burgau, and surrounding Algarve areas. 
   Book a <a href="/booking.php" class="text-brand-primary underline">table online</a> or <a href="/orders.php" class="text-brand-primary underline">order your favourite meals for takeaway</a> to experience authentic, freshly prepared dishes in a welcoming atmosphere.
 
  </p>
</article>
</div>
</section>
<!-- Back to Top Button -->
<button id="back-to-top" class="fixed bottom-6 right-6 z-50 w-12 h-12 flex items-center justify-center rounded bg-black/80 text-white shadow-lg hover:bg-black hover:scale-110 transition-all duration-300 opacity-0 invisible pointer-events-none">
  <i class="icofont-curved-up text-white"></i>
</button>

<div class="w-full bg-white border-t border-gray-100 overflow-hidden shadow-inner mt-auto">
  
  <div class="relative w-full h-[350px] sm:h-[450px] lg:h-[500px]">
    <iframe 
      src="https://www.openstreetmap.org/export/embed.html?bbox=-8.78562927246094%2C37.070210853362184%2C-8.71396064758301%2C37.1007828330135&amp;layer=mapnik&amp;marker=37.08549838452162%2C-8.749794960021973" 
      class="absolute inset-0 w-full h-full border-0 grayscale-[0.3] contrast-[1.1] hover:grayscale-0 transition-all duration-700"
      allowfullscreen="" 
      loading="lazy" 
      referrerpolicy="no-referrer-when-downgrade">
    </iframe>
    
    <div class="absolute bottom-6 right-6 lg:right-12">
      <a href="https://www.openstreetmap.org/?mlat=37.08550&mlon=-8.74979#map=16/37.08550/-8.74979" 
         target="_blank" 
         class="bg-brand-dark text-white px-5 py-3 rounded font-bold text-xs uppercase tracking-widest shadow-2xl flex items-center gap-2 hover:bg-brand-primary transition-colors">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
        </svg>
        Open in Maps
      </a>
    </div>
  </div>

</div>
    <!-- FOOTER -->
<footer class="mt-auto bg-white border-t border-gray-200">
  <div class="max-w-7xl mx-auto px-6 py-8">
    <div class="flex flex-col md:flex-row justify-between items-center gap-4 text-gray-500 text-xs font-medium">
      
      <div class="order-2 md:order-1">
        Â© 2011â€“2026 <span class="text-brand-dark font-bold">TOMIKâ„¢</span> 
        <span class="mx-2 text-gray-300">|</span> 
        Smart Dining Experience
      </div>

      <div class="order-3 md:order-2 flex flex-wrap justify-center gap-6 uppercase tracking-widest text-[10px] font-bold">
    <a href="/<?= $lang ?>-refund-policy.html" class="hover:text-brand-primary transition-colors">Refund Policy</a>
    <a href="/<?= $lang ?>-privacy.html" class="hover:text-brand-primary transition-colors">Privacy</a>
    <a href="/<?= $lang ?>-terms.html" class="hover:text-brand-primary transition-colors">Terms</a>
    <a href="/<?= $lang ?>-team.html" class="hover:text-brand-primary transition-colors">Our Team</a>
    
    <a href="/status" class="flex items-center gap-2 group hover:text-brand-primary transition-colors">
        <span class="relative flex h-2 w-2">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
            <span class="relative inline-flex rounded-full h-2 w-2 bg-green-500"></span>
        </span>
        <span class="text-gray-400 group-hover:text-brand-primary transition-colors">
            System Online
        </span>
    </a>
</div>

      <div class="order-1 md:order-3 flex items-center gap-2">
        <span>Smart Dinning System ( SaaS ) | Your Digital Waiter by</span>
        <a href="https://4webhub.com" class="transition-all duration-300 grayscale hover:grayscale-0">
          <img src="images/logo-default.png" alt="Website Design & Web hosting" width="90" class="inline-block" />
        </a>
      </div>

    </div>
  </div>
</footer>
  </div>
<script>
  // Scroll reveal
  const io = new IntersectionObserver(entries => {
    entries.forEach(e => { if (e.isIntersecting) e.target.classList.add('on'); });
  }, { threshold: 0.1 });
  document.querySelectorAll('.reveal').forEach(el => io.observe(el));

  // Active sidebar link on scroll
  const sections = [...document.querySelectorAll('section[id]')];
  const navAs = [...document.querySelectorAll('.nav-a')];
  window.addEventListener('scroll', () => {
    let cur = '';
    sections.forEach(s => { if (window.scrollY >= s.offsetTop - 130) cur = s.id; });
    navAs.forEach(a => {
      const h = a.getAttribute('href');
      a.classList.toggle('active', h === '#' + cur || (cur === '' && h === '#home'));
    });
  }, { passive: true });

  // Close sidebar on nav link click (mobile)
  navAs.forEach(a => a.addEventListener('click', () => {
    document.getElementById('sb-toggle').checked = false;
  }));
</script>
<script>
  // Back to Top Button Logic
  const backToTopBtn = document.getElementById('back-to-top');

  window.addEventListener('scroll', () => {
    if (window.scrollY > 300) { // Show after scrolling down 300px
      backToTopBtn.classList.remove('opacity-0', 'invisible', 'pointer-events-none');
      backToTopBtn.classList.add('opacity-100', 'visible', 'pointer-events-auto');
    } else {
      backToTopBtn.classList.add('opacity-0', 'invisible', 'pointer-events-none');
      backToTopBtn.classList.remove('opacity-100', 'visible', 'pointer-events-auto');
    }
  });

  // Smooth scroll to top when clicked
  backToTopBtn.addEventListener('click', () => {
    window.scrollTo({
      top: 0,
      behavior: 'smooth'
    });
  });
</script>
<script>
let lastScrollTop = 0;

const sidebar = document.getElementById('main-sidebar');
const toggle = document.getElementById('sidebar-toggle');

window.addEventListener('scroll', function () {
    let scrollTop = window.pageYOffset || document.documentElement.scrollTop;

    // ONLY on mobile (important)
    if (window.innerWidth < 1024) {

        // If scrolling down AND menu is open
        if (scrollTop > lastScrollTop && scrollTop > 80 && toggle.checked) {
            
            // CLOSE sidebar
            toggle.checked = false;

        }

    }

    lastScrollTop = scrollTop <= 0 ? 0 : scrollTop;
});
</script>
</body>
</html>