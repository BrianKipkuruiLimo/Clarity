</main>
<footer class="border-top py-4 mt-auto">
    <div class="container small text-body-secondary d-flex flex-wrap justify-content-between gap-2">
        <span>&copy; <?= esc(gmdate('Y')) ?> <?= esc((string) Config::get('app.name', 'Clarity Media Place')) ?></span>
        <span>Conversations with the studio happen by phone, WhatsApp, email or in person.</span>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="/assets/js/app.js"></script>
</body>
</html>
