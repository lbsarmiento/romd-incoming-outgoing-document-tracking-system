
  $(document).ready(function () {
      $("#search").on("input", function () {
          let query = $(this).val().trim();
          if (query.length > 0) {
              $.ajax({
                  url: "search_autocomplete.php",
                  method: "GET",
                  data: { search: query },
                  success: function (data) {
                      $("#autocomplete-list").html(data);
                      $("#autocomplete-list").show();
                  }
              });
          } else {
              $("#autocomplete-list").hide();
          }
      });

      // Hide suggestions when clicking outside
      $(document).on("click", function (e) {
          if (!$(e.target).closest("#search, #autocomplete-list").length) {
              $("#autocomplete-list").hide();
          }
      });

      // Autofill the search box and hide the list when an item is clicked
      $(document).on("click", ".autocomplete-item", function () {
          let value = $(this).data("value");
          $("#search").val(value);
          $("#autocomplete-list").hide();
      });
  });
