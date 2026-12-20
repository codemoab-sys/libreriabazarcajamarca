$(function () {

  var $form = $("#loginForm");
  var $btn = $form.find("button[type='submit']");
  var $btnText = $btn.find(".btn-text");
  var $btnSpinner = $btn.find(".spinner");

  if (localStorage.getItem("libreria_remember_user")) {
    $form.find("input[name='usuario']").val(localStorage.getItem("libreria_remember_user"));
    $form.find("input[name='recordar']").prop("checked", true);
  }

  $form.on("submit", function (e) {
    e.preventDefault();

    var usuario = $form.find("input[name='usuario']").val().trim();
    var password = $form.find("input[name='password']").val();

    if (!usuario || !password) {
      Swal.fire({ icon: "warning", title: "Campos requeridos", text: "Completa todos los campos.", confirmButtonColor: "#2d5a3f" });
      return;
    }

    $btn.prop("disabled", true);
    $btnText.text("Ingresando...");
    $btnSpinner.show();

    $.ajax({
      url: "ajax/login.ajax.php",
      method: "POST",
      data: { usuario: usuario, password: password },
      dataType: "json",
      success: function (resp) {
        if (resp.ok) {
          if ($form.find("input[name='recordar']").is(":checked")) {
            localStorage.setItem("libreria_remember_user", usuario);
          } else {
            localStorage.removeItem("libreria_remember_user");
          }
          Swal.fire({
            icon: "success",
            title: "¡Bienvenido, " + resp.nombre + "!",
            timer: 1500,
            showConfirmButton: false
          }).then(function () {
            window.location.href = "principal";
          });
        } else {
          Swal.fire({ icon: "error", title: "Error de inicio", text: resp.msg || "Credenciales inválidas.", confirmButtonColor: "#2d5a3f" });
          resetButton();
        }
      },
      error: function () {
        Swal.fire({ icon: "error", title: "Error de conexión", text: "No se pudo conectar con el servidor. Intenta de nuevo.", confirmButtonColor: "#2d5a3f" });
        resetButton();
      }
    });
  });

  function resetButton() {
    $btn.prop("disabled", false);
    $btnText.text("Iniciar Sesión");
    $btnSpinner.hide();
  }

  $(".password-toggle").on("click", function () {
    var $input = $(this).parent().find("input");
    var $icon = $(this).find("i");
    if ($input.attr("type") === "password") {
      $input.attr("type", "text");
      $icon.removeClass("fa-eye").addClass("fa-eye-slash");
    } else {
      $input.attr("type", "password");
      $icon.removeClass("fa-eye-slash").addClass("fa-eye");
    }
  });
});
