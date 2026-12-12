fetch('https://example.com/api/data')
  .then(response => {
    if (!response.ok) {
      throw new Error(`Request failed. Status code: ${response.status}`);
    }
    return response.text();
  })
  .then(data => {
    console.log(data);
  })
  .catch(error => {
    console.error(error);
  });
