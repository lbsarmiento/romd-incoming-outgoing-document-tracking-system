    <!-- Library Bundle Script -->
    <script src="../assets/js/core/libs.min.js"></script>
    
    <!-- External Library Bundle Script -->
    <script src="../assets/js/core/external.min.js"></script>
    
    <!-- Widgetchart Script -->
    <script src="../assets/js/charts/widgetcharts.js"></script>
    
    <!-- mapchart Script -->
    <script src="../assets/js/charts/vectore-chart.js"></script>
    <script src="../assets/js/charts/dashboard.js" ></script>
    
    <!-- fslightbox Script -->
    <script src="../assets/js/plugins/fslightbox.js"></script>
    
    <!-- Settings Script -->
    <script src="../assets/js/plugins/setting.js"></script>
    
    <!-- Slider-tab Script -->
    <script src="../assets/js/plugins/slider-tabs.js"></script>
    
    <!-- Form Wizard Script -->
    <script src="../assets/js/plugins/form-wizard.js"></script>
    
    <!-- AOS Animation Plugin-->
    <script src="../assets/vendor/aos/dist/aos.js"></script>
    
    <!-- App Script -->
    <script src="../assets/js/hope-ui.js" defer></script>

    <script type="text/javascript">
        document.addEventListener("DOMContentLoaded", function () {
        const links = document.querySelectorAll('.file-link');

        links.forEach(link => {
            const previewBox = link.nextElementSibling;

            link.addEventListener('mouseover', function () {
                const fileUrl = link.getAttribute('data-preview');

                if (fileUrl.endsWith('.pdf')) {
                    previewBox.innerHTML = `<iframe src="${fileUrl}" style="width: 200px; height: 150px;" frameborder="0"></iframe>`;
                } else if (fileUrl.includes('drive.google.com')) {
                    const driveId = fileUrl.split('/d/')[1]?.split('/')[0];
                    previewBox.innerHTML = `<iframe src="https://drive.google.com/file/d/${driveId}/preview" 
                                                style="width: 200px; height: 150px;" frameborder="0"></iframe>`;
                } else if (/\.(jpg|jpeg|png|gif)$/i.test(fileUrl)) {
                    previewBox.innerHTML = `<img src="${fileUrl}" style="max-width: 200px; max-height: 150px;" />`;
                } else {
                    previewBox.innerHTML = `<p>Preview not available</p>`;
                }
                previewBox.style.display = 'block';
            });
            
            link.addEventListener('mouseout', function () {
                previewBox.style.display = 'none';
                previewBox.innerHTML = ''; // Clear the preview
            });
        });
    });

    </script>