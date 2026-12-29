<?php
// Tutor-only: the NovaTrend "business owner" view — every order placed through the demo storefront (by any
// student, since the sandbox products/orders are shared training data), with its latest payment, and a way to
// move an order through pending -> shipped -> delivered (or cancel it).
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/ApiPlaygroundService.php';

Middleware::requireTutor();
$db = \Models\Connection::getInstance()->getConnection();
$self = url('tutor/apis/demo_orders.php');
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

if (!apx_installed($db)) {
    $page_title = 'Demo Storefront Orders';
    ob_start();
    echo '<div class="card-tutor p-3"><div class="alert alert-warning mb-0">Not set up yet — ask the office to run System Updates (migration 148).</div></div>';
    $content = ob_get_clean();
    require __DIR__ . '/../../templates/tutor/layout.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Security check failed. Please try again.');
        header('Location: ' . $self);
        exit;
    }
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    if ($orderId && in_array($status, ['pending', 'shipped', 'delivered', 'cancelled'], true)) {
        $db->prepare('UPDATE apx_orders SET status = ? WHERE id = ?')->execute([$status, $orderId]);
        SessionModel::setFlash('success', 'Order #' . $orderId . ' marked ' . $status . '.');
    }
    header('Location: ' . $self);
    exit;
}

$orders = $db->query(
    "SELECT o.*, p.name AS product_name, p.image_url,
            (SELECT status FROM apx_payments pay WHERE pay.order_id = o.id ORDER BY pay.id DESC LIMIT 1) AS payment_status,
            (SELECT method FROM apx_payments pay WHERE pay.order_id = o.id ORDER BY pay.id DESC LIMIT 1) AS payment_method
     FROM apx_orders o
     JOIN apx_products p ON p.id = o.product_id
     ORDER BY o.id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$statusColors = ['pending' => 'secondary', 'shipped' => 'info', 'delivered' => 'success', 'cancelled' => 'danger'];

$page_title = 'Demo Storefront Orders';
ob_start();
?>
<div class="card-tutor p-3 p-md-4 mb-3">
    <h5 class="fw-bold mb-1"><i class="fas fa-box text-success me-2"></i>Demo Storefront Orders</h5>
    <p class="text-muted small mb-0">Every order placed through the NovaTrend demo storefront's checkout, with its latest simulated payment. Update the status as you'd run a real shop.</p>
</div>

<div class="card-tutor p-3 p-md-4">
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Order</th><th>Product</th><th>Customer</th><th>Qty</th><th>Total</th><th>Payment</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <tr>
                    <td>#<?php echo (int) $o['id']; ?></td>
                    <td class="d-flex align-items-center gap-2">
                        <?php if (!empty($o['image_url'])): ?>
                            <img src="<?php echo $e($o['image_url']); ?>" style="width:32px;height:32px;object-fit:cover;border-radius:6px">
                        <?php endif; ?>
                        <?php echo $e($o['product_name']); ?>
                    </td>
                    <td><?php echo $e($o['customer_name']); ?></td>
                    <td><?php echo (int) $o['quantity']; ?></td>
                    <td>KSh <?php echo number_format((float) $o['total'], 2); ?></td>
                    <td>
                        <?php if ($o['payment_status']): ?>
                            <span class="badge bg-<?php echo $o['payment_status'] === 'confirmed' ? 'success' : ($o['payment_status'] === 'failed' ? 'danger' : 'secondary'); ?>"><?php echo $e($o['payment_status']); ?></span>
                            <span class="text-muted small d-block"><?php echo $e(str_replace('_', ' ', (string) $o['payment_method'])); ?></span>
                        <?php else: ?>
                            <span class="text-muted small">No payment</span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge bg-<?php echo $statusColors[$o['status']] ?? 'secondary'; ?>"><?php echo $e($o['status']); ?></span></td>
                    <td>
                        <form method="POST" class="d-flex gap-1">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="order_id" value="<?php echo (int) $o['id']; ?>">
                            <select name="status" class="form-select form-select-sm" style="width:auto">
                                <?php foreach (['pending', 'shipped', 'delivered', 'cancelled'] as $s): ?>
                                    <option value="<?php echo $s; ?>" <?php echo $s === $o['status'] ? 'selected' : ''; ?>><?php echo ucfirst($s); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-sm btn-outline-success">Update</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$orders): ?>
                <tr><td colspan="8" class="text-muted text-center py-3">No orders placed yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
