<div class="login-wrapper">
  <div class="login-box">
    <div class="login-box-body">
      <div class="login-logo">
        <img src="<?= versionarRecurso('vistas/img/imglogin/new-logo.png') ?>" alt="LIBRERIA BAZAR CAJAMARCA E.I.R.L.">
        <!-- <p class="login-brand">LIBRERIA BAZAR CAJAMARCA E.I.R.L.</p> -->
      </div>
      <p class="login-welcome">¡Bienvenido de vuelta!</p>

      <form id="loginForm" method="post" autocomplete="on">
        <div class="form-group">
          <div class="input-group">
            <span class="input-group-addon"><i class="fa fa-user"></i></span>
            <input type="text" class="form-control" name="usuario" placeholder="Usuario" required autofocus>
          </div>
        </div>

        <div class="form-group">
          <div class="input-group">
            <span class="input-group-addon"><i class="fa fa-lock"></i></span>
            <input type="password" class="form-control" name="password" placeholder="Contraseña" required>
          </div>
          <button type="button" class="password-toggle" tabindex="-1">
            <i class="fa fa-eye"></i>
          </button>
        </div>

        <div class="login-options">
          <label>
            <input type="checkbox" name="recordar"> Recordarme
          </label>
        </div>

        <button type="submit" class="btn btn-login btn-primary btn-block">
          <span class="btn-text">Iniciar Sesión</span>
          <span class="spinner" style="display:none;"><i class="fa fa-spinner fa-pulse"></i></span>
        </button>
      </form>

      <div class="login-footer">
        &copy; 2026 LIBRERIA BAZAR CAJAMARCA E.I.R.L. Todos los derechos reservados.
      </div>
    </div>
  </div>
</div>
