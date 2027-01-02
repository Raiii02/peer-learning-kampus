function showAuthPanel(panel) {
  var login = document.getElementById('loginPanel');
  var reg = document.getElementById('registerPanel');
  var tabLogin = document.getElementById('tabLogin');
  var tabRegister = document.getElementById('tabRegister');

  if (panel === 'register') {
    login.classList.add('is-hidden');
    reg.classList.remove('is-hidden');
    tabLogin.classList.remove('active');
    tabRegister.classList.add('active');
  } else {
    reg.classList.add('is-hidden');
    login.classList.remove('is-hidden');
    tabRegister.classList.remove('active');
    tabLogin.classList.add('active');
  }
}
if (window.location.hash === '#register') {
  showAuthPanel('register');
}
