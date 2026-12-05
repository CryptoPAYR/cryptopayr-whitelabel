<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="<?= e(url('/assets/js/app.js')) ?>?v=<?= WL_VERSION ?>"></script>
<?= View::$foot ?>
<?= setting('custom_footer_html') /* admin-supplied, output as-is by design */ ?>
