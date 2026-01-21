<?php
session_start();
require '../config.php';

// Simple admin authentication (for demo - enhance for production)
if (!isset($_SESSION['admin_logged_in'])) {
    $_SESSION['admin_logged_in'] = true; // Auto-login for demo
}

// Get filter parameters (normalize to our DB statuses)
$status_filter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';
$date_filter = $_GET['date'] ?? '';

// Build query
$where_conditions = [];
$params = [];
$types = '';

if (!empty($status_filter) && $status_filter !== 'all') {
    // Map URL-friendly status to DB values (case-insensitive)
    $where_conditions[] = "status = ?";
    $params[] = strtoupper($status_filter);
    $types .= 's';
}

if (!empty($search)) {
    // Search across orders, orders.sku, and order_items/product name
    $where_conditions[] = "(order_no LIKE ? OR name LIKE ? OR phone LIKE ? OR email LIKE ? OR member_id LIKE ? OR sku LIKE ? OR EXISTS (SELECT 1 FROM order_items oi JOIN products p ON oi.sku = p.sku WHERE oi.order_id = orders.id AND (oi.sku LIKE ? OR p.name LIKE ?)))";
    $search_term = "%$search%";
    // we need 8 placeholders above
    for ($i = 0; $i < 8; $i++) {
        $params[] = $search_term;
        $types .= 's';
    }
}

if (!empty($date_filter)) {
    $where_conditions[] = "DATE(created_at) = ?";
    $params[] = $date_filter;
    $types .= 's';
}

$where_sql = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get orders
$query = "SELECT * FROM orders $where_sql ORDER BY created_at DESC LIMIT 200";
$stmt = $conn->prepare($query);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$orders = $stmt->get_result();

// Get counts for common statuses (we'll fetch dynamic counts)
$counts = [];
$status_list = ['PENDING','PAID','COLLECTED','CANCELLED'];
foreach ($status_list as $s) {
    $r = $conn->query("SELECT COUNT(*) as cnt FROM orders WHERE status = '" . $conn->real_escape_string($s) . "'");
    $counts[$s] = $r ? intval($r->fetch_assoc()['cnt']) : 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1" name="viewport" />
    <title>Admin Portal - <?php echo htmlspecialchars(EVENT_NAME); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="icon" href="../assets/favicon.png"/>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
    <style>
        body { font-family: 'Inter', sans-serif; background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%); }
        .sidebar { background: linear-gradient(180deg, #1e293b 0%, #334155 100%); box-shadow: 4px 0 15px rgba(0,0,0,0.1); }
        .main-content { background: rgba(255,255,255,0.8); backdrop-filter: blur(10px); }
        .card { background: rgba(255,255,255,0.9); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.2); box-shadow: 0 8px 32px rgba(0,0,0,0.1); }
        .stat-card { transition: all 0.3s ease; cursor: pointer; }
        .stat-card:hover { transform: translateY(-5px); box-shadow: 0 20px 40px rgba(0,0,0,0.1); }
        .table-row { transition: all 0.2s ease; }
        .table-row:hover { background: rgba(213,23,31,0.05); }
        .action-btn { transition: all 0.2s ease; }
        .nav-item:hover { background: rgba(255,255,255,0.1); padding-left: 1.5rem; }
        .nav-item.active { background: linear-gradient(90deg,#d5171f 0%,#FF1111 100%); border-right: 4px solid #fff; }
        .modal { background: rgba(0,0,0,0.5); backdrop-filter: blur(5px); }
    </style>
</head>

<body class="bg-gray-50">
    <!-- Mobile Menu Button -->
    <div class="md:hidden fixed top-4 left-4 z-50">
        <button id="mobile-menu-btn" class="bg-slate-800 text-white p-3 rounded-xl shadow-lg">
            <i class="fas fa-bars"></i>
        </button>
    </div>

    <!-- Sidebar -->
    <div id="sidebar" class="sidebar fixed left-0 top-0 h-full w-64 z-40 md:translate-x-0">
        <div class="p-6 border-b border-slate-600">
            <div class="flex items-center space-x-3">
                <img src="../assets/logo-putih-sasia.png" alt="Logo" class="w-10 h-10">
                <div>
                    <h2 class="text-white font-bold text-lg">Admin Portal</h2>
                    <p class="text-slate-300 text-xs">Collection Management</p>
                </div>
            </div>
        </div>
        <nav class="p-4">
            <ul class="space-y-2">
                <li>
                    <a href="admin.php" class="nav-item active flex items-center space-x-3 text-white p-3 rounded-lg">
                        <i class="fas fa-dashboard w-5"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="#collections" class="nav-item flex items-center space-x-3 text-slate-300 hover:text-white p-3 rounded-lg">
                        <i class="fas fa-box w-5"></i>
                        <span>Collections</span>
                    </a>
                </li>
                <li>
                    <a href="#analytics" class="nav-item flex items-center space-x-3 text-slate-300 hover:text-white p-3 rounded-lg">
                        <i class="fas fa-chart-line w-5"></i>
                        <span>Analytics</span>
                    </a>
                </li>
                <li>
                    <a href="#users" class="nav-item flex items-center space-x-3 text-slate-300 hover:text-white p-3 rounded-lg">
                        <i class="fas fa-users w-5"></i>
                        <span>Users</span>
                    </a>
                </li>
            </ul>
        </nav>
        <div class="absolute bottom-0 left-0 right-0 p-4 border-t border-slate-600">
            <div class="flex items-center space-x-3 text-white mb-3">
                <div class="w-8 h-8 bg-red-500 rounded-full flex items-center justify-center">
                    <i class="fas fa-user text-sm"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium truncate">Admin</p>
                    <p class="text-xs text-slate-300 truncate">Administrator</p>
                </div>
            </div>
            <a href="logout.php" class="block w-full bg-red-600 hover:bg-red-700 text-white text-center py-2 rounded-lg transition-colors duration-200">
                <i class="fas fa-sign-out-alt mr-2"></i>Logout
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="md:ml-64 min-h-screen">
        <!-- Header -->
        <header class="main-content bg-white shadow-sm border-b border-gray-200 px-6 py-4">
            <div class="flex justify-between items-center">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Collection Management</h1>
                    <p class="text-gray-600 text-sm"><?php echo htmlspecialchars(EVENT_NAME); ?></p>
                </div>
                <div class="flex items-center space-x-4">
                    <!-- bulk action removed per request -->

                    <div class="text-right">
                        <p class="text-sm font-medium text-gray-900">Admin</p>
                        <p class="text-xs text-gray-500">Administrator</p>
                    </div>
                    <div class="w-10 h-10 bg-gradient-to-br from-red-500 to-red-600 rounded-full flex items-center justify-center">
                        <i class="fas fa-user text-white text-sm"></i>
                    </div>
                </div>
            </div>
        </header>

        <div class="p-6">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <!-- Pending: list pending payment -->
                <div class="card stat-card rounded-2xl p-6 cursor-pointer" data-status="pending">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-12 h-12 bg-yellow-100 rounded-xl flex items-center justify-center">
                                <i class="fas fa-clock text-yellow-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-4">
                            <p class="text-2xl font-bold text-gray-900"><?php echo $counts['PENDING'] ?? 0; ?></p>
                            <p class="text-sm font-medium text-gray-600">Pending Payment</p>
                        </div>
                    </div>
                </div>

                <!-- Paid: previously Ready Pickup (show paid orders) -->
                <div class="card stat-card rounded-2xl p-6 cursor-pointer" data-status="paid">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center">
                                <i class="fas fa-credit-card text-blue-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-4">
                            <p class="text-2xl font-bold text-gray-900"><?php echo $counts['PAID'] ?? 0; ?></p>
                            <p class="text-sm font-medium text-gray-600">Paid (Ready for Pickup)</p>
                        </div>
                    </div>
                </div>

                <!-- Collected -->
                <div class="card stat-card rounded-2xl p-6 cursor-pointer" data-status="collected">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-12 h-12 bg-gray-100 rounded-xl flex items-center justify-center">
                                <i class="fas fa-archive text-gray-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-4">
                            <p class="text-2xl font-bold text-gray-900"><?php echo $counts['COLLECTED'] ?? 0; ?></p>
                            <p class="text-sm font-medium text-gray-600">Collected</p>
                        </div>
                    </div>
                </div>

                <!-- Cancelled -->
                <div class="card stat-card rounded-2xl p-6 cursor-pointer" data-status="cancelled">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-12 h-12 bg-red-100 rounded-xl flex items-center justify-center">
                                <i class="fas fa-times-circle text-red-600 text-lg"></i>
                            </div>
                        </div>
                        <div class="ml-4">
                            <p class="text-2xl font-bold text-gray-900"><?php echo $counts['CANCELLED'] ?? 0; ?></p>
                            <p class="text-sm font-medium text-gray-600">Cancelled</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="search-container card rounded-2xl p-6 mb-6">
                <form method="GET" id="searchForm" class="flex flex-col md:flex-row gap-4 items-end">
                    <div class="flex-1">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Search</label>
                        <div class="relative">
                            <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                            <input type="text" name="search" id="searchInput" value="<?php echo htmlspecialchars($search); ?>" placeholder="Order no, name, phone, email" class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-xl" />
                        </div>
                    </div>
                    <div class="w-full md:w-48">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                        <select name="status" id="statusFilter" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl">
                                <option value="">All Status</option>
                                <option value="pending" <?php echo ($status_filter === 'pending') ? 'selected' : ''; ?>>Pending</option>
                                <option value="paid" <?php echo ($status_filter === 'paid') ? 'selected' : ''; ?>>Paid</option>
                                <option value="collected" <?php echo ($status_filter === 'collected') ? 'selected' : ''; ?>>Collected</option>
                                <option value="cancelled" <?php echo ($status_filter === 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" id="searchBtn" class="action-btn bg-red-600 hover:bg-red-700 text-white px-6 py-2.5 rounded-xl font-semibold"><i class="fas fa-search mr-2"></i>Search</button>
                        <a href="admin.php" class="action-btn bg-gray-500 hover:bg-gray-600 text-white px-6 py-2.5 rounded-xl font-semibold">Clear</a>
                    </div>
                </form>
            </div>

            <div class="card rounded-2xl overflow-hidden">
                <div class="px-6 py-4 bg-gradient-to-r from-gray-50 to-gray-100 border-b">
                    <div class="flex justify-between items-center">
                        <h3 class="text-lg font-bold text-gray-900">Collection Requests</h3>
                        <span class="text-sm text-gray-500">Total: <?php echo $orders->num_rows; ?> records</span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-600 uppercase tracking-wider">Order No</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-600 uppercase tracking-wider">Customer</th>
                                <!-- Items column removed per request -->
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-600 uppercase tracking-wider">Amount</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-600 uppercase tracking-wider">Date</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-600 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-600 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php if ($orders->num_rows > 0): ?>
                                <?php while ($order = $orders->fetch_assoc()): ?>
                                    <tr class="table-row">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($order['order_no']); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?></div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($order['name']); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars($order['email']); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars($order['phone']); ?></div>
                                        </td>

                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-semibold text-gray-900">RM<?php echo number_format($order['total_amount'],2); ?></div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <?php echo date('d/m/Y', strtotime($order['created_at'])); ?><br>
                                            <div class="text-xs text-gray-500"><?php echo date('H:i', strtotime($order['created_at'])); ?></div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold <?php echo $order['status']==='PENDING' ? 'bg-yellow-100 text-yellow-800' : ($order['status']==='PAID' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-800'); ?>">
                                                <?php echo htmlspecialchars($order['status']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex space-x-2">
                                                <a href="order_detail.php?no=<?php echo urlencode($order['order_no']); ?>" class="action-btn bg-blue-500 hover:bg-blue-600 text-white px-3 py-1 rounded-lg text-xs font-semibold"><i class="fas fa-eye mr-1"></i>View</a>
                                                <?php
                                                    // Prepare WhatsApp link for reminder (clean phone digits, assume local country if leading 0 -> 60)
                                                    $raw_phone = preg_replace('/[^0-9+]/', '', $order['phone'] ?? '');
                                                    $wa_phone = $raw_phone;
                                                    if ($wa_phone !== '' && strpos($wa_phone, '+') !== 0) {
                                                        // If starts with 0, replace with country code 60 (Malaysia) - adjust if needed
                                                        if (strpos($wa_phone, '0') === 0) {
                                                            $wa_phone = '60' . substr($wa_phone, 1);
                                                        }
                                                    }
                                                    $wa_msg = rawurlencode("Hello, your order " . ($order['order_no'] ?? '') . " is ready for pickup. Invoice: " . ($order['order_no'] ?? '') . "\nPlease bring this invoice when collecting. Thank you.");
                                                    $wa_link = ($wa_phone !== '') ? ('https://wa.me/' . $wa_phone . '?text=' . $wa_msg) : '#';
                                                ?>
                                                <?php if ($order['status'] === 'PENDING'): ?>
                                                    <a href="update_status.php?no=<?php echo urlencode($order['order_no']); ?>&status=PAID" class="action-btn bg-blue-500 hover:bg-blue-600 text-white px-3 py-1 rounded-lg text-xs font-semibold confirm-action" data-confirm="Mark order <?php echo $order['order_no']; ?> as PAID?"><i class="fas fa-play mr-1"></i>Mark Paid</a>
                                                <?php elseif ($order['status'] === 'PAID'): ?>
                                                    <a href="update_status.php?no=<?php echo urlencode($order['order_no']); ?>&status=COLLECTED" class="action-btn bg-green-500 hover:bg-green-600 text-white px-3 py-1 rounded-lg text-xs font-semibold confirm-action" data-confirm="Mark order <?php echo $order['order_no']; ?> as COLLECTED?"><i class="fas fa-check mr-1"></i>Mark Collected</a>
                                                    <a href="<?php echo htmlspecialchars($wa_link); ?>" target="_blank" class="action-btn bg-yellow-400 hover:bg-yellow-500 text-white px-3 py-1 rounded-lg text-xs font-semibold confirm-action" data-confirm="Send pickup reminder via WhatsApp to <?php echo htmlspecialchars($order['phone']); ?> for order <?php echo $order['order_no']; ?>?" rel="noopener noreferrer"><i class="fab fa-whatsapp mr-1"></i>Send Reminder</a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6">
                                        <div class="p-8 text-center text-gray-500">No orders found</div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal placeholders -->
    <div id="detailModal" class="modal hidden fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="card bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div class="px-6 py-4 border-b border-gray-200">
                <div class="flex justify-between items-center">
                    <h3 class="text-lg font-bold text-gray-900">Submission Details</h3>
                    <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xl"></i></button>
                </div>
            </div>
            <div class="p-6" id="modalContent"></div>
        </div>
    </div>

    <script>
        // Mobile menu
        document.getElementById('mobile-menu-btn').addEventListener('click', function(){ document.getElementById('sidebar').classList.toggle('open'); });

        // Auto-refresh every 30s
        setTimeout(function(){ window.location.reload(); }, 30000);

        function closeModal(){ document.getElementById('detailModal').classList.add('hidden'); }

        // Stat card click filtering: navigate to same page with status query param
        document.querySelectorAll('.stat-card[data-status]').forEach(card => {
            card.addEventListener('click', function() {
                const status = this.getAttribute('data-status');
                const url = new URL(window.location.href);
                url.searchParams.set('status', status);
                url.searchParams.set('page', '1');
                window.location = url.toString();
            });
            // make keyboard accessible
            card.setAttribute('tabindex', '0');
            card.addEventListener('keypress', function(e){ if (e.key === 'Enter') this.click(); });
        });
    </script>
    
    <!-- Action confirmation modal -->
    <div id="actionConfirmModal" class="modal hidden fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="card bg-white rounded-2xl max-w-lg w-full p-6 text-center">
            <h3 id="actionConfirmTitle" class="text-lg font-bold mb-2">Confirm Action</h3>
            <p id="actionConfirmMessage" class="text-sm text-gray-700 mb-6">Are you sure?</p>
            <div class="flex justify-center gap-3">
                <button id="actionConfirmNo" class="btn btn-secondary">Cancel</button>
                <button id="actionConfirmYes" class="btn btn-primary">Yes, proceed</button>
            </div>
        </div>
    </div>

    <script>
        // Confirmation modal handler for links with .confirm-action and data-confirm
        (function(){
            var modal = document.getElementById('actionConfirmModal');
            var msgEl = document.getElementById('actionConfirmMessage');
            var yesBtn = document.getElementById('actionConfirmYes');
            var noBtn = document.getElementById('actionConfirmNo');
            var pendingHref = null;

            function showModal(message, href) {
                pendingHref = href;
                msgEl.textContent = message;
                modal.classList.remove('hidden');
            }

            function hideModal(){
                pendingHref = null;
                modal.classList.add('hidden');
            }

            document.body.addEventListener('click', function(e){
                var a = e.target.closest && e.target.closest('.confirm-action');
                if (!a) return;
                e.preventDefault();
                var conf = a.getAttribute('data-confirm') || 'Are you sure?';
                var href = a.getAttribute('href');
                showModal(conf, href);
            });

            noBtn.addEventListener('click', function(){ hideModal(); });

            yesBtn.addEventListener('click', function(){
                if (!pendingHref) { hideModal(); return; }
                // If it's a wa.me link, open in new tab; otherwise navigate current window
                try {
                    if (pendingHref.indexOf('wa.me') !== -1) {
                        window.open(pendingHref, '_blank');
                    } else {
                        window.location = pendingHref;
                    }
                } catch (err) {
                    console.error(err);
                }
                hideModal();
            });
        })();
    </script>
</body>
</html>