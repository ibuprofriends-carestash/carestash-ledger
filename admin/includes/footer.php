
        </div>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
    </script>

    <script>

        const sidebar = document.getElementById(
            'adminSidebar'
        );

        const sidebarToggle = document.getElementById(
            'sidebarToggle'
        );

        const sidebarOverlay = document.getElementById(
            'sidebarOverlay'
        );

        function setSidebar(open) {

            sidebar.classList.toggle('open', open);

            sidebarOverlay.classList.toggle(
                'visible',
                open
            );

            sidebarToggle.setAttribute(
                'aria-expanded',
                String(open)
            );

            sidebarToggle.setAttribute(
                'aria-label',
                open ? 'Close navigation' : 'Open navigation'
            );

        }

        if (sidebar && sidebarToggle && sidebarOverlay) {

            sidebarToggle.addEventListener(
                'click',
                function () {

                    setSidebar(
                        !sidebar.classList.contains('open')
                    );

                }
            );

            sidebarOverlay.addEventListener(
                'click',
                function () {

                    setSidebar(false);

                }
            );

            document.addEventListener(
                'keydown',
                function (event) {

                    if (event.key === 'Escape') {

                        setSidebar(false);

                    }

                }
            );

            window.addEventListener('resize', function () {

                if (window.innerWidth > 900) {

                    setSidebar(false);

                }

            });

        }

    </script>

    <?php
require_once __DIR__ . '/../../includes/duplicate_guard.php';
dg_render_modal();
?>

</body>

</html>