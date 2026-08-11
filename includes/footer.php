<script src="assets/libs/jquery/jquery.min.js"></script>
<script src="assets/libs/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/libs/datatables/jquery.dataTables.min.js"></script>
<script src="assets/libs/datatables/dataTables.bootstrap5.min.js"></script>
<script src="assets/js/app.js"></script>
<?php if (isset($extra_js) && is_array($extra_js)): ?>
    <?php foreach ($extra_js as $js): ?>
        <script src="<?php echo Helpers::e($js); ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>
</div><!-- /#page -->
    <footer class="page-footer d-flex justify-content-between align-items-center">
        <span>Microfinance System — Loan Management</span>
        <span>&copy; <?php echo date('Y'); ?></span>
    </footer>
</div><!-- /#main -->
</body>
</html>