const SecurityUtils = {
  STATE_CHANGING_METHODS: ['POST', 'PUT', 'DELETE', 'PATCH'],

  escapeHtml: function(unsafe) {
    const div = document.createElement('div');
    div.textContent = unsafe;
    return div.innerHTML;
  },

  setTextContent: function(elementId, text) {
    const element = document.getElementById(elementId);
    if (element) {
      element.textContent = text; // textContent prevents XSS
    }
  },

  displayMessage: function(elementId, message, color) {
    const element = document.getElementById(elementId);
    if (element) {
      this.setTextContent(elementId, message);
      element.style.color = color;
      element.classList.remove('d-none');
    }
  },

  hideElement: function(elementId) {
    const element = document.getElementById(elementId);
    if (element) {
      element.classList.add('d-none');
    }
  },

  showElement: function(elementId) {
    const element = document.getElementById(elementId);
    if (element) {
      element.classList.remove('d-none');
    }
  },

  validateEmail: function(email) {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
  },

  validateNumericCode: function(code, length = 6) {
    const regex = new RegExp(`^\\d{${length}}$`);
    return regex.test(code);
  },

  sanitizeInput: function(input) {
    return input.trim();
  },

  getCSRFToken: async function() {
    try {
      const response = await fetch('./php/api/users.php?action=get-csrf-token', {
        method: 'GET',
        credentials: 'include',
      });

      if (response.ok) {
        const data = await response.json();
        return data.csrf_token;
      }
    } catch (error) {
      console.error('Error getting CSRF token:', error);
    }
    return null;
  },

  safeApiRequest: async function(url, options = {}, includeCSRF = true) {
    try {
      let body = options.body;

      // Add CSRF token for state-changing requests
      if (includeCSRF && this.STATE_CHANGING_METHODS.includes(options.method)) {
        const csrfToken = await this.getCSRFToken();
        
        if (csrfToken && body) {
          const bodyData = JSON.parse(body);
          bodyData.csrf_token = csrfToken;
          body = JSON.stringify(bodyData);
        }
      }

      const response = await fetch(url, {
        ...options,
        body: body,
        credentials: 'include',
      });

      const data = await response.json();
      
      return {
        success: response.ok,
        status: response.status,
        data: data
      };
    } catch (error) {
      console.error('API request error:', error);
      return {
        success: false,
        status: 0,
        data: { error: 'Error connecting to server' }
      };
    }
  },

  setSessionData: function(key, value) {
    try {
      sessionStorage.setItem(key, JSON.stringify(value));
    } catch (error) {
      console.error('Error storing session data:', error);
    }
  },

  getSessionData: function(key) {
    try {
      const item = sessionStorage.getItem(key);
      return item ? JSON.parse(item) : null;
    } catch (error) {
      console.error('Error retrieving session data:', error);
      return null;
    }
  },

  removeSessionData: function(key) {
    try {
      sessionStorage.removeItem(key);
    } catch (error) {
      console.error('Error removing session data:', error);
    }
  },

  formatTime: function(seconds) {
    const minutes = Math.floor(seconds / 60);
    const secs = seconds % 60;
    
    if (minutes > 0) {
      return `${minutes} minute${minutes > 1 ? 's' : ''} and ${secs} second${secs !== 1 ? 's' : ''}`;
    }
    
    return `${secs} second${secs !== 1 ? 's' : ''}`;
  },

  safeRedirect: function(url) {
    // Validate that URL is relative or from same origin
    if (url.startsWith('/') || url.startsWith('./') || url.startsWith('../')) {
      window.location.href = url;
    } else {
      console.error('Invalid redirect URL');
    }
  },

  clearForm: function(formId) {
    const form = document.getElementById(formId);
    if (form) {
      form.reset();
    }
  },

  setButtonState: function(buttonId, disabled) {
    const button = document.getElementById(buttonId);
    if (button) {
      button.disabled = disabled;
    }
  },

  addClass: function(elementId, className) {
    const element = document.getElementById(elementId);
    if (element) {
      element.classList.add(className);
    }
  },

  removeClass: function(elementId, className) {
    const element = document.getElementById(elementId);
    if (element) {
      element.classList.remove(className);
    }
  }
};

if (typeof module !== 'undefined' && module.exports) {
  module.exports = SecurityUtils;
}