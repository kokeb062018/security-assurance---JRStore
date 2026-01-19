document.addEventListener("DOMContentLoaded", async () => {
  const user = sessionStorage.getItem("user");
  const USER_API_URL = "./php/api/users.php";

  if (user) {
    const userData = JSON.parse(user);
    const adminPath = "/admin.html";

    if (!userData.is_admin && window.location.pathname === adminPath) {
      window.location.href = "user.html";
      return;
    }

    if (userData.is_admin) {
      addAdminLinks();
    } else {
      addUserLinks();
    }
  } else {
    addLoginRegisterLinks();

    // Redirect to login if trying to access protected pages
    const protectedPaths = [
      "/user.html",
      "/checkout.html",
      "/orders.html",
      "/cart.html",
      "/admin.html",
    ];

    if (protectedPaths.includes(window.location.pathname)) {
      window.location.href = "login.html";
    }
  }

  function addLoginRegisterLinks() {
    const navbar = document.getElementById("navbar");
    if (!navbar) return;

    // Check if links already exist
    if (
      document.getElementById("loginLink") ||
      document.getElementById("registerLink")
    ) {
      return;
    }

    const loginLink = document.createElement("a");
    loginLink.href = "login.html";
    loginLink.id = "loginLink";
    loginLink.textContent = "Login";

    const registerLink = document.createElement("a");
    registerLink.href = "register.html";
    registerLink.id = "registerLink";
    registerLink.textContent = "Register";

    navbar.appendChild(loginLink);
    navbar.appendChild(registerLink);
  }

  function addUserLinks() {
    const navbar = document.getElementById("navbar");
    if (!navbar) return;

    // Check if links already exist
    if (
      document.getElementById("cartLink") ||
      document.getElementById("myAccountLink") ||
      document.getElementById("logoutLink")
    ) {
      return;
    }

    const cartLink = document.createElement("a");
    cartLink.href = "cart.html";
    cartLink.id = "cartLink";
    cartLink.textContent = "Cart";

    const myAccountLink = document.createElement("a");
    myAccountLink.href = "user.html";
    myAccountLink.id = "myAccountLink";
    myAccountLink.textContent = "My Account";

    const logoutLink = document.createElement("a");
    logoutLink.href = "#";
    logoutLink.id = "logoutLink";
    logoutLink.className = "text-danger";
    logoutLink.textContent = "Logout";

    navbar.appendChild(cartLink);
    navbar.appendChild(myAccountLink);
    navbar.appendChild(logoutLink);
    bindLogout();
  }

  function addAdminLinks() {
    const navbar = document.getElementById("navbar");
    if (!navbar) return;
    
    // Check if links already exist
    if (document.getElementById("productsLink") || document.getElementById("ordersLink") || document.getElementById("usersLink")) {
      return;
    }

    // Clear existing links
    navbar.innerHTML = '';

    const homeLink = document.createElement("a");
    homeLink.href = "admin.html";
    homeLink.id = "homeLink";
    homeLink.textContent = "Home";

    const productsLink = document.createElement("a");
    productsLink.href = "admin-products.html";
    productsLink.id = "productsLink";
    productsLink.textContent = "Products Dashboard";
    
    const ordersLink = document.createElement("a");
    ordersLink.href = "admin-orders.html";
    ordersLink.id = "ordersLink";
    ordersLink.textContent = "Orders Dashboard";

    const usersLink = document.createElement("a");
    usersLink.href = "admin-users.html";
    usersLink.id = "usersLink";
    usersLink.textContent = "Users Dashboard";

    const logoutLink = document.createElement("a");
    logoutLink.href = "#";
    logoutLink.id = "logoutLink";
    logoutLink.textContent = "Logout";
    
    navbar.appendChild(homeLink);
    navbar.appendChild(productsLink);
    navbar.appendChild(ordersLink);
    navbar.appendChild(usersLink);
    navbar.appendChild(logoutLink);
    bindLogout();
  }


  function bindLogout() {
    const logoutLink = document.getElementById("logoutLink");
    if (!logoutLink) return;

    logoutLink.addEventListener("click", async () => {
      try {
        await fetch(`${USER_API_URL}?action=logout`, {
          method: "POST",
          credentials: "include",
        });
      } catch (err) {
        console.error("Error en logout:", err);
      }

      sessionStorage.removeItem("user");
      window.location.href = "login.html";
    });
  }
});
